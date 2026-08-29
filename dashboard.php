<?php
session_start();
date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/functions.php';

$student = ensure_valid_student($conn);
$studentDbId = (int) $student['id'];

expire_reservations($conn);

function get_total(mysqli $conn, string $sql): int
{
    try {
        $result = $conn->query($sql);
        $row = $result->fetch_assoc();
        return (int) ($row['total'] ?? 0);
    } catch (mysqli_sql_exception $e) {
        return 0;
    }
}

$availableSpaces = get_total($conn, "SELECT COUNT(*) AS total FROM study_spaces WHERE LOWER(status) = 'available'");
$availableBooks = get_total($conn, "SELECT COALESCE(SUM(copies_available), 0) AS total FROM books");

$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM reservations WHERE student_id = ? AND LOWER(status) = 'active' AND end_time > NOW()");
$stmt->bind_param('i', $studentDbId);
$stmt->execute();
$reservedSpaces = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);

$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM borrow_records WHERE student_id = ? AND LOWER(status) = 'borrowed'");
$stmt->bind_param('i', $studentDbId);
$stmt->execute();
$borrowedBooks = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);

$stmt = $conn->prepare("SELECT r.*, s.space_name, s.location, s.type
    FROM reservations r
    INNER JOIN study_spaces s ON r.space_id = s.id
    WHERE r.student_id = ? AND LOWER(r.status) = 'active' AND r.end_time > NOW()
    ORDER BY r.end_time ASC
    LIMIT 1");
$stmt->bind_param('i', $studentDbId);
$stmt->execute();
$activeReservation = $stmt->get_result()->fetch_assoc();

$stmt = $conn->prepare("SELECT br.*, b.title, b.author
    FROM borrow_records br
    INNER JOIN books b ON br.book_id = b.id
    WHERE br.student_id = ? AND LOWER(br.status) = 'borrowed'
    ORDER BY br.due_date ASC");
$stmt->bind_param('i', $studentDbId);
$stmt->execute();
$myBorrowedBooks = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>StudyHub Dashboard</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');

        :root {
            --dark: #05271f;
            --green: #0b3f31;
            --green2: #246c47;
            --cream: #eeece5;
            --white: #ffffff;
            --muted: #5e655f;
            --border: #e8e6de;
            --danger: #f5d4d1;
            --dangerText: #8f2f2a;
            --shadow: 0 18px 45px rgba(19, 35, 28, 0.10);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            font-family: 'Inter', Arial, sans-serif;
            background:
                radial-gradient(circle at top right, rgba(36,108,71,0.18), transparent 35%),
                linear-gradient(135deg, #f8f6ee, var(--cream));
            color: var(--dark);
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        button {
            font-family: inherit;
        }

        .sidebar {
            position: fixed;
            inset: 0 auto 0 0;
            width: 255px;
            min-height: 100vh;
            background: linear-gradient(180deg, #082c22, #05271f);
            color: white;
            display: flex;
            flex-direction: column;
            padding: 24px 14px;
            z-index: 30;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 13px;
            margin-bottom: 34px;
            padding: 0 7px;
        }

        .brand-icon {
            width: 52px;
            height: 52px;
            border-radius: 18px;
            background: linear-gradient(135deg, #1e7a52, #8abd71);
            display: grid;
            place-items: center;
            font-weight: 900;
        }

        .brand h2 {
            font-size: 22px;
        }

        .brand p {
            font-size: 13px;
            opacity: 0.78;
        }

        .nav-menu {
            display: grid;
            gap: 9px;
        }

        .nav-menu a {
            padding: 14px 16px;
            border-radius: 14px;
            font-weight: 800;
            font-size: 14px;
            color: rgba(255,255,255,0.86);
            transition: 0.2s ease;
        }

        .nav-menu a:hover,
        .nav-menu a.active {
            background: rgba(255,255,255,0.14);
            color: white;
            transform: translateX(3px);
        }

        .logout-btn {
            margin-top: auto;
            background: #ffe3df;
            color: #852b24;
            padding: 13px 18px;
            border-radius: 14px;
            font-weight: 900;
            text-align: center;
        }

        .main-content {
            margin-left: 255px;
            min-height: 100vh;
            padding: 24px 28px 48px;
        }

        .topbar {
            min-height: 66px;
            background: rgba(255,255,255,0.92);
            border-radius: 20px;
            padding: 0 24px;
            display: flex;
            align-items: center;
            gap: 16px;
            box-shadow: var(--shadow);
            margin-bottom: 24px;
            animation: fadeUp 0.45s ease both;
        }

        .menu-btn {
            display: none;
            border: none;
            background: var(--green);
            color: white;
            width: 42px;
            height: 42px;
            border-radius: 13px;
            font-size: 18px;
            cursor: pointer;
        }

        .topbar-label {
            color: var(--muted);
            font-size: 13px;
            font-weight: 700;
        }

        .topbar-user strong {
            font-weight: 900;
        }

        .topbar-user span {
            color: var(--green2);
            font-weight: 800;
            margin-left: 8px;
        }

        .hero-card,
        .stat-card,
        .panel {
            background: rgba(255,255,255,0.94);
            border-radius: 22px;
            box-shadow: var(--shadow);
            animation: fadeUp 0.55s ease both;
        }

        .hero-card {
            background:
                radial-gradient(circle at 84% 25%, rgba(255,255,255,0.24), transparent 28%),
                linear-gradient(135deg, #0b3f31, #26734f);
            color: white;
            padding: 38px;
            margin-bottom: 22px;
            overflow: hidden;
        }

        .hero-card h1 {
            font-size: clamp(30px, 4vw, 48px);
            line-height: 1.05;
            margin-bottom: 12px;
        }

        .hero-card p {
            max-width: 760px;
            color: rgba(255,255,255,0.92);
            line-height: 1.7;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 22px;
        }

        .btn {
            border: none;
            border-radius: 12px;
            min-height: 44px;
            padding: 12px 17px;
            cursor: pointer;
            font-weight: 900;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: 0.2s ease;
        }

        .btn.white {
            background: white;
            color: var(--green);
        }

        .btn.light {
            background: #eef2ef;
            color: var(--dark);
        }

        .btn:hover {
            transform: translateY(-2px);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 18px;
            margin-bottom: 22px;
        }

        .stat-card {
            padding: 23px 22px;
            position: relative;
            overflow: hidden;
        }

        .stat-card::after {
            content: '';
            position: absolute;
            right: -28px;
            top: -28px;
            width: 86px;
            height: 86px;
            border-radius: 50%;
            background: rgba(36,108,71,0.10);
        }

        .stat-card h3 {
            font-size: 38px;
            margin-bottom: 6px;
        }

        .stat-card p {
            color: var(--muted);
            font-weight: 800;
        }

        .dashboard-columns {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 18px;
        }

        .panel {
            padding: 24px;
        }

        .panel-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 14px;
            margin-bottom: 18px;
        }

        .panel h2 {
            font-size: 24px;
        }

        .mini-record {
            padding: 18px;
            border: 1px solid var(--border);
            border-radius: 16px;
            margin-bottom: 13px;
            background: linear-gradient(135deg, #ffffff, #fbfaf6);
            transition: 0.2s ease;
        }

        .mini-record:hover,
        .stat-card:hover {
            transform: translateY(-3px);
        }

        .mini-record h3 {
            margin: 10px 0 7px;
            font-size: 19px;
        }

        .mini-record p,
        .empty-text {
            color: #4a504c;
            line-height: 1.6;
        }

        .badge {
            display: inline-flex;
            border-radius: 999px;
            padding: 7px 12px;
            text-transform: uppercase;
            font-weight: 900;
            font-size: 11px;
        }

        .badge.green {
            background: #e4f7e9;
            color: #16603b;
        }

        .badge.beige {
            background: #f0eadf;
            color: #665b47;
        }

        .sidebar-backdrop {
            display: none;
        }

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(16px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 850px) {
            .sidebar {
                transform: translateX(-110%);
                transition: 0.25s ease;
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .sidebar-backdrop.show {
                display: block;
                position: fixed;
                inset: 0;
                background: rgba(0,0,0,0.35);
                z-index: 25;
            }

            .main-content {
                margin-left: 0;
                padding: 18px;
            }

            .menu-btn {
                display: grid;
                place-items: center;
            }

            .dashboard-columns,
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <main class="main-content">
        <?php require_once __DIR__ . '/header.php'; ?>

        <section class="hero-card">
            <h1>Study Space Tracker and Library System</h1>
            <p>
                Welcome, <?php echo e($student['full_name']); ?>. You can reserve study spaces,
                borrow books, return books, and view your activity summary.
            </p>

            <div class="hero-actions">
                <a href="study_spaces.php" class="btn white">Reserve Study Space</a>
                <a href="library.php" class="btn light">Browse Library</a>
            </div>
        </section>

        <section class="stats-grid">
            <div class="stat-card">
                <h3><?php echo $availableSpaces; ?></h3>
                <p>Available Spaces</p>
            </div>

            <div class="stat-card">
                <h3><?php echo $reservedSpaces; ?></h3>
                <p>My Reserved Spaces</p>
            </div>

            <div class="stat-card">
                <h3><?php echo $availableBooks; ?></h3>
                <p>Available Book Copies</p>
            </div>

            <div class="stat-card">
                <h3><?php echo $borrowedBooks; ?></h3>
                <p>My Borrowed Books</p>
            </div>
        </section>

        <section class="dashboard-columns">
            <div class="panel">
                <div class="panel-header">
                    <h2>My Study Space Reservation</h2>
                    <a href="study_spaces.php" class="btn light">View Spaces</a>
                </div>

                <?php if ($activeReservation): ?>
                    <div class="mini-record">
                        <span class="badge green">Active</span>
                        <h3><?php echo e($activeReservation['space_name']); ?></h3>
                        <p><strong>Location:</strong> <?php echo e($activeReservation['location']); ?></p>
                        <p><strong>Type:</strong> <?php echo e($activeReservation['type']); ?></p>
                        <p><strong>Ends:</strong> <?php echo e(format_datetime($activeReservation['end_time'])); ?></p>
                    </div>
                <?php else: ?>
                    <p class="empty-text">You have no active study space reservation.</p>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-header">
                    <h2>My Borrowed Books</h2>
                    <a href="library.php" class="btn light">Open Library</a>
                </div>

                <?php if ($myBorrowedBooks && $myBorrowedBooks->num_rows > 0): ?>
                    <?php while ($book = $myBorrowedBooks->fetch_assoc()): ?>
                        <div class="mini-record">
                            <span class="badge beige">Borrowed</span>
                            <h3><?php echo e($book['title']); ?></h3>
                            <p><strong>Author:</strong> <?php echo e($book['author']); ?></p>
                            <p><strong>Due Date:</strong> <?php echo e(format_date($book['due_date'])); ?></p>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p class="empty-text">You have no borrowed books.</p>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const menuBtn = document.getElementById('menuBtn');
            const sidebar = document.getElementById('sidebar');
            const backdrop = document.getElementById('sidebarBackdrop');

            if (menuBtn && sidebar && backdrop) {
                menuBtn.addEventListener('click', function () {
                    sidebar.classList.toggle('show');
                    backdrop.classList.toggle('show');
                });

                backdrop.addEventListener('click', function () {
                    sidebar.classList.remove('show');
                    backdrop.classList.remove('show');
                });
            }

            document.querySelectorAll('[data-confirm]').forEach(function (item) {
                item.addEventListener('click', function (event) {
                    if (!confirm(item.getAttribute('data-confirm'))) {
                        event.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>