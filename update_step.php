<?php
declare(strict_types=1);
/**
 * Progress + resume endpoint for the safe updater.
 * The per-update token (printed inside the maintenance / wait pages, including the PUBLIC maintenance
 * page) only allows advancing the already-planned queue and reading the phase — it never accepts file
 * paths. A rollback is destructive, so it additionally needs POST + CSRF + a signed-in account that may
 * run updates. Rate-limited.
 */
$__out = ['ok' => false];
$isUpdater = false;                                 // set below when a signed-in updater account is calling
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

try {
    require __DIR__ . '/core/bootstrap.php';

    $token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
    $s = update_state_read();

    // The token is visible to every visitor while an update runs, so it is not a secret: it may only
    // advance the queue. Destructive actions and internal details need a signed-in updater account.
    if (!empty($_COOKIE['ysid_admin'])) {
        start_session('ysid_admin');
        $me = function_exists('admin_current') ? admin_current() : null;
        $isUpdater = $me !== null
            && (string)($me['status'] ?? 'active') === 'active'
            && (!function_exists('team_can') || team_can('updater'));
    }

    $respond = static function (array $state) use ($s, $isUpdater): void {
        $phase = (string)($state['phase'] ?? 'idle');
        $total = (int)($state['total'] ?? 0);
        $done = (int)($state['done'] ?? 0);
        $meta = [
            'download' => 'تنزيل الحزمة',
            'extract'  => 'فكّ الضغط',
            'plan'     => 'قراءة سجل الملفات المتغيّرة',
            'apply'    => 'استبدال الملفات',
            'verify'   => 'التحقق النهائي',
            'done'     => 'اكتمل التحديث',
            'failed'   => 'توقّف التحديث',
            'rolledback' => 'تم التراجع',
            'idle'     => 'لا تحديث جارٍ',
        ][$phase] ?? $phase;
        $tail = ($phase === 'apply' && $total > 0) ? ' · ' . $done . '/' . $total . ' ملف' : '';
        echo json_encode([
            'ok'          => true,
            'phase'       => $phase,
            'phase_label' => $meta . $tail,
            'meta'        => $meta . $tail,
            'percent'     => (int)($state['percent'] ?? 0),
            'done'        => $done,
            'total'       => $total,
            'eta'         => (int)($state['eta'] ?? 0),
            'current'     => $isUpdater ? (string)($state['current'] ?? '') : '',
            'errors'      => $isUpdater ? array_slice((array)($state['errors'] ?? []), -5) : [],
            'done_all'    => in_array($phase, ['done', 'idle', 'rolledback'], true),
        ], JSON_UNESCAPED_UNICODE);
    };

    if (!$s || !update_token_ok($token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Abuse guard: a page can poll ~once per second, nothing more. It must never be the reason an update
    // stalls (e.g. a not-yet-migrated database), so a failure here is ignored.
    if (function_exists('rate_hit')) { try { rate_hit('update_step:' . hmac(client_ip()), 240, 60); } catch (Throwable $e) {} }

    // Manual rollback from the admin overlay (same update only): POST + CSRF + updater session.
    if (isset($_POST['rollback']) || isset($_GET['rollback'])) {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$isUpdater || !csrf_ok()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        try {
            $s = update_rollback($s);
            // A browser form (the admin overlay button) goes back to the panel; an API caller gets JSON.
            if (str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/html')) redirect(url('admin/'));
            $respond(['phase' => $s['phase'], 'percent' => 0, 'total' => 0, 'done' => 0]);
        } catch (Throwable $e) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    $before = (string)($s['phase'] ?? '');
    $state = update_step();
    $state['phase'] = (string)($state['phase'] ?? $before);
    $state['eta'] = isset($state['eta']) ? (int)$state['eta'] : 0;
    $respond($state);
} catch (Throwable $e) {
    error_log('[update_step] ' . $e->getMessage());
    http_response_code(200);                       // never break the waiting page
    echo json_encode(['ok' => false, 'phase' => 'failed', 'phase_label' => 'تعذّر إكمال الخطوة', 'meta' => 'تعذّر إكمال الخطوة — راجع لوحة التحكم', 'percent' => 0, 'errors' => $isUpdater ? [$e->getMessage()] : []], JSON_UNESCAPED_UNICODE);
}
