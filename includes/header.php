<?php
declare(strict_types=1);

if (!defined('DESAPP_INIT')) {
    http_response_code(403);
    exit('Akses langsung dilarang.');
}

$village = $village ?? get_village_profile($conn);
$pageTitle = $pageTitle ?? 'Dashboard';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($pageTitle); ?> - DESAPP | <?php echo e($village['village_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?php echo e(base_url('assets/css/custom.css')); ?>" rel="stylesheet">
</head>
<body class="desapp-body">
<div class="desapp-wrapper">