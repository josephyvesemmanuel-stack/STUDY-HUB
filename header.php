<?php
$studentHeader = get_current_student($conn);
?>
<header class="topbar">
    <button class="menu-btn" type="button" id="menuBtn">☰</button>

    <div>
        <p class="topbar-label">Logged in as</p>
        <p class="topbar-user">
            <strong><?php echo e($studentHeader['full_name'] ?? 'Student'); ?></strong>
            <span><?php echo e($studentHeader['student_id'] ?? ''); ?></span>
        </p>
    </div>
</header>