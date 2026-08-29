<?php
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-icon">SH</div>
        <div>
            <h2>StudyHub</h2>
            <p>Library System</p>
        </div>
    </div>

    <nav class="nav-menu">
        <a href="dashboard.php" class="<?php echo $currentPage === 'dashboard.php' ? 'active' : ''; ?>">Dashboard</a>
        <a href="study_spaces.php" class="<?php echo $currentPage === 'study_spaces.php' ? 'active' : ''; ?>">Study Spaces</a>
        <a href="library.php" class="<?php echo $currentPage === 'library.php' ? 'active' : ''; ?>">Library System</a>
        <a href="activity.php" class="<?php echo $currentPage === 'activity.php' ? 'active' : ''; ?>">My Activity Summary</a>
    </nav>

    <a href="logout.php" class="logout-btn" data-confirm="Are you sure you want to logout?">Logout</a>
</aside>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>