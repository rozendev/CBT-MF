<?php
/**
 * Bundle page head — kiosk-integration.js PERTAMA, lalu aset lokal bundle.
 * Variabel: $pageTitle, $assetVersion (sha256 12-char file assets), $baseUrl (server base),
 * $school (name/tagline/logo relatif bundle, dipanggang UiBundleBuilder saat build).
 */
$school = ($school ?? []) + ['name' => 'CBT', 'tagline' => '', 'logo' => ''];
?>
<!DOCTYPE html>
<html lang="id" class="kiosk-bundle">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <title><?= esc($pageTitle) ?> — <?= esc($school['name']) ?></title>
    <script src="assets/kiosk-integration.js?v=<?= esc($assetVersion) ?>"></script>
    <link rel="stylesheet" href="assets/exam-app.css?v=<?= esc($assetVersion) ?>">
    <script>
        window.KIOSK_BUNDLE = true;
        window.__KIOSK_BUNDLE__ = true;
        window.KIOSK_BASE_URL = <?= json_encode($baseUrl) ?>;
        window.KIOSK_WS_URL = <?= json_encode($wsUrl ?? '') ?>;
    </script>
    <script src="assets/cbt-proto.js?v=<?= esc($assetVersion) ?>"></script>
    <script src="assets/activity-polling.js?v=<?= esc($assetVersion) ?>"></script>
    <link rel="stylesheet" href="assets/kiosk-bundle.css?v=<?= esc($assetVersion) ?>">
</head>
