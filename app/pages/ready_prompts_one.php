<?php
declare(strict_types=1);
/** One ready-made prompt → a standalone interactive HTML file (inline, or downloaded with ?download=1). */
if (!table_exists('ready_prompts') || !preg_match('/^[a-z0-9-]{1,80}$/', (string)$arg)) return false;
$p = row('SELECT * FROM ready_prompts WHERE slug=? AND hidden=0', [$arg]);
if (!$p) return false;
// The file is self-contained (inline CSS/JS, optional example image preview): it needs its own policy, never the hub's.
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: blob:; base-uri 'none'; form-action 'none'");
if (isset($_GET['download'])) header('Content-Disposition: attachment; filename="prompt-' . $p['slug'] . '.html"');
echo prompts_ready_html($p, LANG, lurl('ready-prompts/' . $p['slug']) . '?download=1');
exit;
