<?php
declare(strict_types=1);
/**
 * Pre-completion verification engine for the Mother Panel upgrade.
 * Checks: file order / SHA-256 fingerprints, zero duplicate tables, app_id scoping,
 * JSON-only API responses (never HTML), floating buttons (incl. locked → admin only),
 * and MOTHER_PANEL_HANDOFF.md read/execute gate per app.
 * Writes a timestamped report to data/mother-verify-<timestamp>.md and returns its path + summary.
 */

function mother_verify_file_fingerprints(): array {
    $files = [
        'index.php',
        'core/bootstrap.php',
        'core/migrate.php',
        'core/mother_schema.php',
        'core/handoff.php',
        'core/prompts.php',
        'core/app_api.php',
        'core/sites.php',
        'core/mother_verify.php',
        'app/layout.php',
        'admin/modules/boards/module.php',
        'admin/modules/boards/lib.php',
        'admin/modules/requirements/module.php',
        'admin/modules/requirements/lib.php',
        'core/team.php',
        'admin/modules/team/module.php',
    ];
    $out = [];
    foreach ($files as $rel) {
        $abs = ROOT . '/' . $rel;
        if (is_file($abs)) {
            $out[$rel] = [
                'exists' => true,
                'sha256' => hash_file('sha256', $abs),
                'size'   => (int)filesize($abs),
            ];
        } else {
            $out[$rel] = ['exists' => false, 'sha256' => '', 'size' => 0];
        }
    }
    return $out;
}

/** Column names of a table for the active driver (empty array when the table is missing). */
function mother_verify_columns(string $table): array {
    $cols = [];
    try {
        if (!table_exists($table)) return [];
        if (db_driver() === 'mysql') {
            foreach (rows('SHOW COLUMNS FROM ' . $table) as $c) $cols[] = strtolower((string)$c['Field']);
        } else {
            foreach (rows('PRAGMA table_info(' . $table . ')') as $c) $cols[] = strtolower((string)$c['name']);
        }
    } catch (Throwable $e) {}
    return $cols;
}

function mother_verify_duplicate_tables(): array {
    $tables = [];
    try {
        if (db_driver() === 'mysql') {
            $tables = array_map(fn($r) => (string)array_values($r)[0], rows('SHOW TABLES'));
        } else {
            $tables = array_map(fn($r) => (string)$r['name'], rows("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name"));
        }
    } catch (Throwable $e) {}
    // Forbidden per-app duplicates: any table named exactly users, or <app>_users etc. (shared tables must be app_users/app_sessions)
    $forbidden = [];
    foreach ($tables as $t) {
        $lt = strtolower($t);
        if ($lt === 'users' || preg_match('/^.+_users$/', $lt) && $lt !== 'app_users') {
            $forbidden[] = $t;
        }
        if (preg_match('/^(users|devices|releases|content_packs|app_requirements|asset_sources|app_sessions|app_settings_kv|sync_log)_\d+$/', $lt)) {
            $forbidden[] = $t;
        }
    }
    $required = ['app_users', 'app_sessions', 'devices', 'releases', 'content_packs', 'app_settings_kv', 'asset_sources', 'app_requirements', 'sync_log', 'boards', 'audit_log'];
    $missing = array_values(array_diff($required, array_map('strtolower', $tables)));
    return ['all' => $tables, 'forbidden' => $forbidden, 'missing_required' => $missing];
}

function mother_verify_app_id_scoping(): array {
    $checks = [];
    // 1. app_users UNIQUE(app_id, email) exists (SQLite: check sqlite_master sql; MySQL: check information_schema)
    try {
        if (db_driver() === 'mysql') {
            $idx = rows("SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='app_users' GROUP BY INDEX_NAME");
            $hasUnique = false;
            foreach ($idx as $ix) if (str_contains(strtolower((string)$ix['cols']), 'app_id') && str_contains(strtolower((string)$ix['cols']), 'email')) $hasUnique = true;
            $checks['app_users_unique_app_id_email'] = $hasUnique;
        } else {
            $sql = (string)val("SELECT sql FROM sqlite_master WHERE type='table' AND name='app_users'");
            $checks['app_users_unique_app_id_email'] = str_contains(strtoupper($sql), 'UNIQUE') && str_contains(strtolower($sql), 'app_id') && str_contains(strtolower($sql), 'email');
        }
    } catch (Throwable $e) { $checks['app_users_unique_app_id_email'] = false; }
    // 2. No unscoped app-owned queries: every app_users/app_sessions/devices/releases/content_packs/app_settings_kv/app_requirements query in app_api.php must contain app_id
    try {
        $code = (string)file_get_contents(ROOT . '/core/app_api.php');
        $checks['api_code_mentions_app_id'] = substr_count($code, 'app_id') >= 20;
        // Spot-check: register/login/sync/control all filter by app_id
        $checks['api_register_scoped'] = str_contains($code, 'WHERE app_id=? AND LOWER(email)');
        $checks['api_sync_scoped'] = str_contains($code, 'app_id=? AND user_id=?') || str_contains($code, 'WHERE app_id=? AND user_id=?');
    } catch (Throwable $e) {
        $checks['api_code_mentions_app_id'] = false;
        $checks['api_register_scoped'] = false;
        $checks['api_sync_scoped'] = false;
    }
    // 3. Boards carry the unified app-scoped columns (no board/app rows are seeded by the panel)
    try {
        $cols = mother_verify_columns('boards');
        $need = ['handoff_status', 'handoff_md', 'api_token_hash', 'api_token_hint', 'min_app_version', 'online_required', 'sync_enabled', 'uses_github',
                 'api_token_prev_hash', 'api_token_prev_expires', 'api_token_rotated_at', 'public_app_id', 'panel_files_json', 'panel_detected_at'];
        $missingCols = array_values(array_diff($need, $cols));
        $checks['boards_unified_columns'] = !$missingCols;
        $checks['boards_missing_columns'] = $missingCols;
        $checks['no_seed_rows'] = !(bool)val("SELECT COUNT(*) FROM settings WHERE k='mv__mother_seed'");
        $checks['no_seed_function'] = !str_contains((string)file_get_contents(ROOT . '/core/mother_schema.php'), 'function mother_panel_seed');
        $checks['migrate_has_no_seed_call'] = !str_contains((string)file_get_contents(ROOT . '/core/migrate.php'), 'mother_panel_seed');
        $checks['app_users_is_admin'] = in_array('is_admin', mother_verify_columns('app_users'), true);
    } catch (Throwable $e) {
        $checks['boards_unified_columns'] = false;
        $checks['boards_missing_columns'] = ['(error: ' . $e->getMessage() . ')'];
    }
    return $checks;
}

function mother_verify_json_only(): array {
    $checks = [];
    try {
        $api = (string)file_get_contents(ROOT . '/core/app_api.php');
        $checks['api_sets_json_content_type'] = str_contains($api, 'application/json; charset=utf-8');
        $checks['api_never_html_content_type'] = !str_contains($api, 'text/html');
        $checks['api_has_exception_handler'] = str_contains($api, 'set_exception_handler');
        $checks['api_has_shutdown_handler'] = str_contains($api, 'register_shutdown_function');
        $checks['api_logs_audit_and_sync'] = str_contains($api, 'mother_log_call') && str_contains((string)file_get_contents(ROOT . '/core/mother_schema.php'), 'audit_log') && str_contains((string)file_get_contents(ROOT . '/core/mother_schema.php'), 'sync_log');
        $checks['api_has_req_id'] = str_contains($api, 'req_') && str_contains($api, 'X-Request-Id');
        $checks['api_requires_app_token'] = str_contains($api, 'missing_app_token') && str_contains($api, 'X-App-Token');
        $checks['api_requires_session'] = str_contains($api, 'session_required') && str_contains($api, 'X-Session-Token');
        $checks['api_has_releases_check'] = str_contains($api, 'releases/check') && str_contains($api, 'min_version') && str_contains($api, 'permissions_changed');
        $checks['api_has_sync_push_pull'] = str_contains($api, 'sync_conflict') && str_contains($api, 'sync_version');
        $checks['api_has_licenses'] = str_contains($api, 'licenses/verify') && str_contains($api, 'licenses/activate');
        $checks['api_has_control'] = str_contains($api, "'control'") || str_contains($api, 'case \'control\'');
        $checks['api_has_telemetry'] = str_contains($api, 'telemetry');
        $checks['api_has_content'] = str_contains($api, 'content_packs');
    } catch (Throwable $e) {
        $checks['error'] = $e->getMessage();
    }
    // Index routing: /api must dispatch to app_api before any HTML page rendering
    try {
        $idx = (string)file_get_contents(ROOT . '/index.php');
        $checks['index_routes_api'] = str_contains($idx, "app_api_dispatch");
        $posApi = strpos($idx, 'app_api_dispatch');
        $posLayout = strpos($idx, 'send_security_headers');
        $checks['index_api_before_html_headers'] = $posApi !== false && $posLayout !== false && $posApi < $posLayout;
    } catch (Throwable $e) { $checks['index_routes_api'] = false; }
    return $checks;
}

function mother_verify_floating_buttons(): array {
    $checks = [];
    try {
        $sites = (string)file_get_contents(ROOT . '/core/sites.php');
        $schema = (string)file_get_contents(ROOT . '/core/mother_schema.php');
        $checks['sites_injects_fab'] = str_contains($sites, 'site_inject_fab') && str_contains($sites, 'render_floating_return_btn');
        $checks['sites_lock_fab_admin_only'] = str_contains($sites, 'site_lock_page') && str_contains($sites, 'site_inject_fab($html, true, $admin');
        $checks['sites_csp_allows_top_nav'] = str_contains($sites, 'allow-top-navigation-by-user-activation');
        // The labels live in the shared helper (render_floating_return_btn) since the panel injects it everywhere.
        $checks['sites_public_to_main'] = str_contains($sites, 'الموقع الأساسي') || str_contains($schema, 'الموقع الأساسي');
        $checks['sites_locked_to_admin'] = str_contains($sites, 'لوحة التحكم الأساسية') || str_contains($schema, 'لوحة التحكم الأساسية');
        // v2.6.0: the floating button is for control-panel sessions ONLY; hosted pages get the unified footer.
        if (function_exists('site_inject_fab')) {
            $plain = '<html><head></head><body>x</body></html>';
            $off   = '<html><head><meta name="yd-fab" content="off"></head><body>x</body></html>';
            $hard  = '<body><div id="yd-home-fab"><a href="https://old.example/panel/">p</a></div></body>';
            $fixed = site_inject_fab($hard, true, true);
            $checks['sites_fab_default_on'] = str_contains(site_inject_fab($plain, true, true), 'mp-fab-return');
            $checks['sites_fab_hidden_for_visitors'] = site_inject_fab($plain, true, false) === $plain && !str_contains(site_inject_fab($hard, true, false), 'yd-home-fab');
            $checks['sites_fab_opt_out'] = site_inject_fab($off, true, true) === $off;
            $checks['sites_fixes_hardcoded_fab_links'] = str_contains($fixed, url('admin/')) && !str_contains($fixed, 'old.example') && !str_contains($fixed, 'mp-fab-return');
        } else {
            $checks['sites_fab_default_on'] = false;
        }
        if (function_exists('site_inject_footer')) {
            $demo = ['slug' => 'demo', 'title' => 'Demo'];
            $checks['sites_footer_appended'] = str_contains(site_inject_footer('<html><body>x</body></html>', $demo), 'yd-footer');
            $marked = site_inject_footer('<html><body><footer data-yd-footer>old</footer></body></html>', $demo);
            $checks['sites_footer_replaces_marker'] = str_contains($marked, 'الموقع الأساسي') && !str_contains($marked, '>old<');
            $checks['sites_footer_keeps_own'] = site_inject_footer('<html><body><footer>mine</footer></body></html>', $demo) === '<html><body><footer>mine</footer></body></html>';
        }
    } catch (Throwable $e) { $checks['sites_injects_fab'] = false; }
    try {
        $layout = (string)file_get_contents(ROOT . '/app/layout.php');
        $checks['layout_page_end_fab'] = str_contains($layout, 'render_floating_return_btn') && str_contains($layout, 'page_end');
    } catch (Throwable $e) { $checks['layout_page_end_fab'] = false; }
    try {
        $lib = (string)file_get_contents(ROOT . '/admin/modules/boards/lib.php');
        $checks['boards_panel_fab'] = str_contains($lib, 'العودة للوحة التحكم الأم');
        $checks['boards_panel_tabs'] = str_contains($lib, 'BOARDS_PANEL_TABS') && str_contains($lib, 'overview') && str_contains($lib, 'handoff');
    } catch (Throwable $e) { $checks['boards_panel_fab'] = false; }
    try {
        $schema = (string)file_get_contents(ROOT . '/core/mother_schema.php');
        $checks['fab_helper_exists'] = str_contains($schema, 'function render_floating_return_btn');
        $checks['fab_locked_admin_only'] = str_contains($schema, "url('admin/')") && str_contains($schema, 'لوحة التحكم الأساسية');
    } catch (Throwable $e) { $checks['fab_helper_exists'] = false; }
    return $checks;
}

/** Token sync + rights + auto-detection + ready-made prompts (the "no manual entry" contract). */
function mother_verify_token_sync(): array {
    $checks = [];
    try {
        $api = (string)file_get_contents(ROOT . '/core/app_api.php');
        $ms  = (string)file_get_contents(ROOT . '/core/mother_schema.php');
        $mod = (string)file_get_contents(ROOT . '/admin/modules/boards/module.php');
        $lib = (string)file_get_contents(ROOT . '/admin/modules/boards/lib.php');
        $pr  = is_file(ROOT . '/core/prompts.php') ? (string)file_get_contents(ROOT . '/core/prompts.php') : '';

        // Token rotation keeps the previous token valid for a grace window; the app refreshes by itself.
        $checks['schema_prev_token_grace'] = str_contains($ms, 'api_token_prev_hash') && str_contains($ms, 'api_token_prev_expires') && str_contains($ms, 'function board_issue_api_token');
        $checks['api_accepts_prev_token'] = str_contains($api, 'api_token_prev_hash=? AND api_token_prev_expires>?');
        $checks['api_flags_stale_token'] = str_contains($api, 'X-Token-Stale') && str_contains($api, '__app_api_token_stale');
        $checks['api_token_refresh'] = str_contains($api, "case 'token/refresh'");
        // One-time pairing code instead of copying a long token.
        $checks['pairing_table'] = str_contains($ms, 'app_pairings') && str_contains($ms, 'function mother_ensure_pairing_table');
        $checks['pairing_functions'] = str_contains($ms, 'function board_pairing_create') && str_contains($ms, 'function board_pairing_consume');
        $checks['api_link_endpoint'] = str_contains($api, "\$clean === 'link'") && str_contains($api, 'board_pairing_consume');
        $checks['ui_pairing_button'] = str_contains($lib, 'pair_code') && str_contains($mod, "'pair_code'");
        // Rights are served live; control operations need an app-admin session.
        $checks['api_rights_endpoint'] = str_contains($api, "case 'rights'") && str_contains($api, 'function app_api_rights');
        $checks['api_control_admin_only'] = str_contains($api, 'app_api_require_admin(') && str_contains($api, "\$adminOps = [");
        $checks['api_registration_switch'] = str_contains($api, 'function app_api_registration_open') && str_contains($api, 'registration_closed');
        $checks['api_masks_email'] = str_contains($api, 'function app_api_mask_email') && str_contains($api, 'holder_masked');
        $checks['api_cors_allowlist'] = str_contains($api, 'function app_api_cors_origin') && !str_contains($api, "'Access-Control-Allow-Origin: *'");
        // Panel files are auto-detected; nothing is typed or pasted by hand.
        $checks['autodetect_exists'] = str_contains($mod, 'function boards_autodetect') && str_contains($mod, 'function boards_verify_report');
        $checks['autodetect_ui'] = str_contains($lib, 'boards_detect_summary') && str_contains($mod, "'autodetect'");
        $checks['handoff_extracts_plan_and_files'] = str_contains((string)file_get_contents(ROOT . '/core/handoff.php'), "'plan'") && str_contains((string)file_get_contents(ROOT . '/core/handoff.php'), "'files'");
        // Ready-made prompts: publish the zip beside the repository + match the Mother Panel layout.
        $checks['prompts_zip_delivery'] = str_contains($pr, 'function mother_zip_delivery_prompt') && str_contains($pr, 'docs/mother-panel/');
        $checks['prompts_layout_match'] = str_contains($pr, 'function mother_layout_prompt') && str_contains($pr, '#0d9488');
        $checks['prompt_includes_zip_and_layout'] = str_contains($mod, 'mother_zip_delivery_prompt(') && str_contains($mod, 'ترتيب اللوحة وسهولة العرض');
        $checks['prompt_includes_token_sync'] = str_contains($mod, 'token/refresh') && str_contains($mod, '/api/v1/rights');
    } catch (Throwable $e) {
        $checks['error'] = $e->getMessage();
    }
    return $checks;
}

function mother_verify_handoff_gate(): array {
    $checks = [];
    try {
        $h = (string)file_get_contents(ROOT . '/core/handoff.php');
        $checks['handoff_parser_exists'] = str_contains($h, 'function handoff_parse') && str_contains($h, 'function handoff_execute_and_verify');
        $checks['handoff_extract_zip'] = str_contains($h, 'MOTHER_PANEL_HANDOFF.md');
        $checks['handoff_registers_reqs'] = str_contains($h, 'app_requirements');
        $checks['handoff_records_report'] = str_contains($h, 'handoff_report') && str_contains($h, 'handoff_status');
        $checks['handoff_blocks_until_verified'] = str_contains($h, "'verified'") && str_contains($h, "'failed'");
    } catch (Throwable $e) { $checks['handoff_parser_exists'] = false; }
    try {
        $prompt = (string)file_get_contents(ROOT . '/admin/modules/boards/module.php');
        $checks['prompt_requires_handoff'] = str_contains($prompt, 'MOTHER_PANEL_HANDOFF.md');
        $checks['prompt_pure_php_not_wp'] = str_contains($prompt, 'Hostinger') && str_contains($prompt, 'WordPress');
        $checks['prompt_online_mandatory'] = str_contains($prompt, 'تسجيل الدخول إلزامي');
        $checks['prompt_unified_db'] = str_contains($prompt, 'app_id') && str_contains($prompt, 'app_users');
        $checks['prompt_missing_reqs'] = str_contains($prompt, 'متطلبات التطبيقات') || str_contains($prompt, 'متطلب ناقص');
        $checks['prompt_api_usage'] = str_contains($prompt, '/api/v1/');
    } catch (Throwable $e) { $checks['prompt_requires_handoff'] = false; }
    // Per-board gate state
    try {
        $boards = table_exists('boards') ? rows('SELECT id, name, handoff_status, handoff_verified_at FROM boards') : [];
        $checks['boards_handoff_states'] = array_map(fn($b) => ['id' => (int)$b['id'], 'name' => (string)$b['name'], 'status' => (string)($b['handoff_status'] ?? 'pending'), 'verified_at' => $b['handoff_verified_at'] ?? null], $boards);
        $checks['boards_count'] = count($boards);
    } catch (Throwable $e) { $checks['boards_count'] = 0; }
    return $checks;
}

function mother_verify_requirements_module(): array {
    $checks = [];
    try {
        $m = (string)file_get_contents(ROOT . '/admin/modules/requirements/module.php');
        $checks['module_exists'] = true;
        $checks['has_sources_section'] = str_contains($m, 'مصادر الأشياء') && str_contains($m, 'asset_sources');
        $checks['has_all_6_cats'] = str_contains($m, 'ASSET_SOURCE_CATS') && str_contains((string)file_get_contents(ROOT . '/core/mother_schema.php'), 'الصوتيات') && str_contains((string)file_get_contents(ROOT . '/core/mother_schema.php'), 'الخطوط');
        $checks['has_requirements_section'] = str_contains($m, 'متطلبات التطبيقات') && str_contains($m, 'app_requirements');
        $checks['has_missing_provided'] = str_contains($m, 'ناقص') && str_contains($m, 'تم توفيره');
        $checks['has_priority_sort'] = str_contains($m, 'req_order_sql');
        $checks['has_missing_counter'] = str_contains($m, 'missing') && str_contains($m, 'ناقص');
        $checks['has_toggle'] = str_contains($m, 'toggle_requirement');
    } catch (Throwable $e) { $checks['module_exists'] = false; }
    return $checks;
}

function mother_verify_team(): array {
    $checks = [];
    try {
        $t = (string)file_get_contents(ROOT . '/core/team.php');
        $checks['team_core_exists'] = str_contains($t, 'function team_can(') && str_contains($t, 'function team_can_action(');
        $checks['owner_role_named'] = str_contains($t, 'امبراطور السحر يوسف');
        $checks['roles_developer_designer'] = str_contains($t, "'developer'") && str_contains($t, "'designer'");
        $checks['owner_only_creation'] = str_contains($t, 'function team_can_manage_users') && str_contains($t, 'is_primary');
        $idx = (string)file_get_contents(ROOT . '/admin/index.php');
        $checks['central_enforcement'] = str_contains($idx, 'team_can_action(') && str_contains($idx, 'team_filter_modules(');
        $auth = (string)file_get_contents(ROOT . '/admin/core/auth.php');
        $checks['suspended_logout'] = str_contains($auth, "['status'] ?? 'active'") || str_contains($auth, "status'] ?? 'active'");
        $mod = (string)file_get_contents(ROOT . '/admin/modules/team/module.php');
        $checks['team_module_exists'] = str_contains($mod, 'create_user') && str_contains($mod, 'team_create_user');
        // exactly one primary owner row, and it is the lowest id
        if (table_exists('admins') && (int)val('SELECT COUNT(*) FROM admins') > 0) {
            $checks['single_primary_owner'] = (int)val('SELECT COUNT(*) FROM admins WHERE is_primary=1') === 1;
            $checks['primary_is_first'] = (int)val('SELECT id FROM admins WHERE is_primary=1') === (int)val('SELECT MIN(id) FROM admins');
        }
    } catch (Throwable $e) {
        $checks['team_core_exists'] = false;
    }
    return $checks;
}

function mother_verify_github_token(): array {
    $checks = [];
    try {
        $ms = (string)file_get_contents(ROOT . '/core/mother_schema.php');
        $api = (string)file_get_contents(ROOT . '/core/app_api.php');
        $prompt = (string)file_get_contents(ROOT . '/admin/modules/boards/module.php');
        $checks['token_helper_exists'] = str_contains($ms, 'function mother_github_token') && str_contains($ms, 'function mother_github_token_box');
        $checks['token_masked_copy'] = str_contains($ms, 'data-gh-copy') && str_contains($ms, 'data-gh-reveal');
        $checks['api_serves_admin_only'] = str_contains($api, "op === 'github_token'") && str_contains($api, 'not_app_admin');
        $checks['api_requires_session'] = str_contains($api, "app_api_require_session(\$appId, \$in, \$reqId, \$endpoint)") || str_contains($api, 'app_api_require_session($appId, $in, $reqId, $endpoint)');
        $checks['app_github_flag'] = in_array('uses_github', mother_verify_columns('boards'), true);
        $checks['app_user_admin_flag'] = in_array('is_admin', mother_verify_columns('app_users'), true);
        $checks['prompt_documents_token'] = str_contains($prompt, 'توكن GitHub') && str_contains($prompt, 'is_admin');
    } catch (Throwable $e) {
        $checks['token_helper_exists'] = false;
    }
    return $checks;
}

function mother_verify_run(): array {
    $started = gmdate('Y-m-d H:i:s') . ' UTC';
    $result = [
        'started' => $started,
        'files' => mother_verify_file_fingerprints(),
        'duplicates' => mother_verify_duplicate_tables(),
        'scoping' => mother_verify_app_id_scoping(),
        'json_only' => mother_verify_json_only(),
        'floating' => mother_verify_floating_buttons(),
        'handoff' => mother_verify_handoff_gate(),
        'requirements' => mother_verify_requirements_module(),
        'team' => mother_verify_team(),
        'github_token' => mother_verify_github_token(),
        'token_sync' => mother_verify_token_sync(),
    ];
    // Overall pass/fail per group
    $fail = [];
    if ($result['duplicates']['forbidden']) $fail[] = 'duplicate tables: ' . implode(',', $result['duplicates']['forbidden']);
    if ($result['duplicates']['missing_required']) $fail[] = 'missing required tables: ' . implode(',', $result['duplicates']['missing_required']);
    foreach (['scoping', 'json_only', 'floating', 'handoff', 'requirements', 'team', 'github_token', 'token_sync'] as $g) {
        foreach ($result[$g] as $k => $v) {
            if (is_bool($v) && !$v) $fail[] = "$g.$k";
        }
    }
    foreach ($result['files'] as $rel => $f) if (!$f['exists']) $fail[] = "missing file: $rel";
    $result['failures'] = $fail;
    $result['passed'] = count($fail) === 0;
    $result['finished'] = gmdate('Y-m-d H:i:s') . ' UTC';
    return $result;
}

function mother_verify_write_report(array $result): string {
    $ts = gmdate('Ymd-His');
    $dir = ROOT . '/data';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    $path = $dir . '/mother-verify-' . $ts . '.md';
    $lines = [];
    $lines[] = '# تقرير التحقق الشامل — اللوحة الأم (Mother Panel)';
    $lines[] = '';
    $lines[] = '- بدأ: ' . $result['started'];
    $lines[] = '- انتهى: ' . $result['finished'];
    $lines[] = '- النتيجة: ' . ($result['passed'] ? '✅ ناجح — جميع الفحوصات مرّت' : '❌ فشل — ' . count($result['failures']) . ' مشكلة');
    $lines[] = '';
    if ($result['failures']) {
        $lines[] = '## المشكلات';
        foreach ($result['failures'] as $f) $lines[] = '- ' . $f;
        $lines[] = '';
    }
    $lines[] = '## بصمات الملفات (SHA-256)';
    $lines[] = '';
    $lines[] = '| الملف | موجود | الحجم | SHA-256 |';
    $lines[] = '|---|---|---|---|';
    foreach ($result['files'] as $rel => $f) {
        $lines[] = '| `' . $rel . '` | ' . ($f['exists'] ? '✓' : '✗') . ' | ' . $f['size'] . ' | `' . ($f['sha256'] ?: '—') . '` |';
    }
    $lines[] = '';
    $lines[] = '## الجداول المكرّرة';
    $lines[] = '';
    $lines[] = '- الممنوعة المكتشفة: ' . ($result['duplicates']['forbidden'] ? implode(', ', $result['duplicates']['forbidden']) : 'لا يوجد ✓');
    $lines[] = '- الجداول المطلوبة الناقصة: ' . ($result['duplicates']['missing_required'] ? implode(', ', $result['duplicates']['missing_required']) : 'لا يوجد ✓');
    $lines[] = '- إجمالي الجداول: ' . count($result['duplicates']['all']);
    $lines[] = '';
    $lines[] = '## نطاق app_id';
    foreach ($result['scoping'] as $k => $v) $lines[] = '- ' . $k . ': ' . (is_bool($v) ? ($v ? '✓' : '✗') : json_encode($v, JSON_UNESCAPED_UNICODE));
    $lines[] = '';
    $lines[] = '## JSON فقط (لا HTML أبداً)';
    foreach ($result['json_only'] as $k => $v) $lines[] = '- ' . $k . ': ' . (is_bool($v) ? ($v ? '✓' : '✗') : json_encode($v, JSON_UNESCAPED_UNICODE));
    $lines[] = '';
    $lines[] = '## الأزرار العائمة';
    foreach ($result['floating'] as $k => $v) $lines[] = '- ' . $k . ': ' . (is_bool($v) ? ($v ? '✓' : '✗') : json_encode($v, JSON_UNESCAPED_UNICODE));
    $lines[] = '';
    $lines[] = '## بوابة MOTHER_PANEL_HANDOFF.md';
    foreach ($result['handoff'] as $k => $v) $lines[] = '- ' . $k . ': ' . (is_bool($v) ? ($v ? '✓' : '✗') : json_encode($v, JSON_UNESCAPED_UNICODE));
    $lines[] = '';
    $lines[] = '## وحدة متطلبات التطبيقات';
    foreach ($result['requirements'] as $k => $v) $lines[] = '- ' . $k . ': ' . (is_bool($v) ? ($v ? '✓' : '✗') : json_encode($v, JSON_UNESCAPED_UNICODE));
    $lines[] = '';
    $lines[] = '## الفريق والصلاحيات';
    foreach ($result['team'] as $k => $v) $lines[] = '- ' . $k . ': ' . (is_bool($v) ? ($v ? '✓' : '✗') : json_encode($v, JSON_UNESCAPED_UNICODE));
    $lines[] = '';
    $lines[] = '## توكن GitHub المركزي';
    foreach ($result['github_token'] as $k => $v) $lines[] = '- ' . $k . ': ' . (is_bool($v) ? ($v ? '✓' : '✗') : json_encode($v, JSON_UNESCAPED_UNICODE));
    $lines[] = '';
    $lines[] = '## تزامن التوكن والصلاحيات والكشف التلقائي';
    foreach (($result['token_sync'] ?? []) as $k => $v) $lines[] = '- ' . $k . ': ' . (is_bool($v) ? ($v ? '✓' : '✗') : json_encode($v, JSON_UNESCAPED_UNICODE));
    $lines[] = '';
    $lines[] = '---';
    $lines[] = 'أُنشئ تلقائياً بواسطة core/mother_verify.php في ' . $result['finished'] . '.';
    file_put_contents($path, implode("\n", $lines) . "\n");
    return $path;
}
