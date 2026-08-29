<?php
session_start();
date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/functions.php';

$student = ensure_valid_student($conn);
$studentDbId = (int) $student['id'];

expire_reservations($conn);

$stmt = $conn->prepare("SELECT r.*, s.space_name, s.location, s.type
    FROM reservations r
    INNER JOIN study_spaces s ON r.space_id = s.id
    WHERE r.student_id = ?
    ORDER BY r.id DESC");
$stmt->bind_param('i', $studentDbId);
$stmt->execute();
$reservations = $stmt->get_result();

$stmt = $conn->prepare("SELECT br.*, b.title, b.author, b.category
    FROM borrow_records br
    INNER JOIN books b ON br.book_id = b.id
    WHERE br.student_id = ?
    ORDER BY br.id DESC");
$stmt->bind_param('i', $studentDbId);
$stmt->execute();
$borrowHistory = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>My Activity Summary</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
        :root{--dark:#05271f;--green:#0b3f31;--green2:#246c47;--cream:#eeece5;--muted:#5e655f;--border:#e8e6de;--danger:#f5d4d1;--dangerText:#8f2f2a;--shadow:0 18px 45px rgba(19,35,28,.10)}
        *{box-sizing:border-box;margin:0;padding:0}
        body{min-height:100vh;font-family:'Inter',Arial,sans-serif;background:radial-gradient(circle at top right,rgba(36,108,71,.18),transparent 35%),linear-gradient(135deg,#f8f6ee,var(--cream));color:var(--dark)}
        a{text-decoration:none;color:inherit}button{font-family:inherit}
        .sidebar{position:fixed;inset:0 auto 0 0;width:255px;min-height:100vh;background:linear-gradient(180deg,#082c22,#05271f);color:#fff;display:flex;flex-direction:column;padding:24px 14px;z-index:30}
        .brand{display:flex;align-items:center;gap:13px;margin-bottom:34px;padding:0 7px}.brand-icon{width:52px;height:52px;border-radius:18px;background:linear-gradient(135deg,#1e7a52,#8abd71);display:grid;place-items:center;font-weight:900}.brand h2{font-size:22px}.brand p{font-size:13px;opacity:.78}
        .nav-menu{display:grid;gap:9px}.nav-menu a{padding:14px 16px;border-radius:14px;font-weight:800;font-size:14px;color:rgba(255,255,255,.86);transition:.2s}.nav-menu a:hover,.nav-menu a.active{background:rgba(255,255,255,.14);color:#fff;transform:translateX(3px)}
        .logout-btn{margin-top:auto;background:#ffe3df;color:#852b24;padding:13px 18px;border-radius:14px;font-weight:900;text-align:center}
        .main-content{margin-left:255px;min-height:100vh;padding:24px 28px 48px}.topbar{min-height:66px;background:rgba(255,255,255,.92);border-radius:20px;padding:0 24px;display:flex;align-items:center;gap:16px;box-shadow:var(--shadow);margin-bottom:24px}.menu-btn{display:none;border:0;background:var(--green);color:white;width:42px;height:42px;border-radius:13px;font-size:18px;cursor:pointer}
        .topbar-label{color:var(--muted);font-size:13px;font-weight:700}.topbar-user strong{font-weight:900}.topbar-user span{color:var(--green2);font-weight:800;margin-left:8px}
        .page-heading,.panel{background:rgba(255,255,255,.94);border-radius:22px;box-shadow:var(--shadow)}.page-heading{padding:30px;margin-bottom:22px}.page-heading-split{display:flex;align-items:center;justify-content:space-between;gap:22px}.page-heading h1{font-size:clamp(28px,3vw,40px);margin-bottom:8px}.page-heading p{color:var(--muted);line-height:1.55}.eyebrow{display:inline-flex;margin-bottom:9px;color:var(--green2);font-weight:900;text-transform:uppercase;font-size:12px;letter-spacing:1.2px}
        .dashboard-columns{display:grid;grid-template-columns:repeat(2,1fr);gap:18px}.panel{padding:24px}.panel-header{display:flex;justify-content:space-between;align-items:center;gap:14px;margin-bottom:18px}.panel h2{font-size:24px}
        .mini-record{padding:18px;border:1px solid var(--border);border-radius:16px;margin-bottom:13px;background:linear-gradient(135deg,#fff,#fbfaf6);transition:.2s}.mini-record:hover{transform:translateY(-3px)}.mini-record h3{margin:10px 0 7px;font-size:19px}.mini-record p,.empty-text{color:#4a504c;line-height:1.6}
        .badge{display:inline-flex;border-radius:999px;padding:7px 12px;text-transform:uppercase;font-weight:900;font-size:11px}.badge.green{background:#e4f7e9;color:#16603b}.badge.red{background:#f8dfdc;color:#93413b}.badge.beige{background:#f0eadf;color:#665b47}
        .btn,button{border:0;border-radius:12px;min-height:44px;padding:12px 17px;cursor:pointer;font-weight:900;display:inline-flex;align-items:center;justify-content:center;transition:.2s}.btn.light{background:#eef2ef;color:var(--dark)}.btn:hover,button:hover{transform:translateY(-2px)}.sidebar-backdrop{display:none}
        @media(max-width:850px){.sidebar{transform:translateX(-110%);transition:.25s}.sidebar.show{transform:translateX(0)}.sidebar-backdrop.show{display:block;position:fixed;inset:0;background:rgba(0,0,0,.35);z-index:25}.main-content{margin-left:0;padding:18px}.menu-btn{display:grid;place-items:center}.dashboard-columns,.page-heading-split{grid-template-columns:1fr}.page-heading-split{display:grid}}
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <main class="main-content">
        <?php require_once __DIR__ . '/header.php'; ?>

        <section class="page-heading page-heading-split">
            <div>
                <span class="eyebrow">Student Records</span>
                <h1>My Activity Summary</h1>
                <p>View your study space reservations and library borrowing records.</p>
            </div>
            <a href="dashboard.php" class="btn light">Back to Dashboard</a>
        </section>

        <section class="dashboard-columns">
            <div class="panel">
                <div class="panel-header">
                    <h2>Study Space History</h2>
                </div>

                <?php if ($reservations && $reservations->num_rows > 0): ?>
                    <?php while ($reservation = $reservations->fetch_assoc()): ?>
                        <?php
                        $status = strtolower($reservation['status']);
                        $badgeClass = $status === 'active' ? 'green' : ($status === 'cancelled' ? 'red' : 'beige');
                        ?>
                        <div class="mini-record">
                            <span class="badge <?php echo $badgeClass; ?>"><?php echo e($reservation['status']); ?></span>
                            <h3><?php echo e($reservation['space_name']); ?></h3>
                            <p><strong>Location:</strong> <?php echo e($reservation['location']); ?></p>
                            <p><strong>Type:</strong> <?php echo e($reservation['type']); ?></p>
                            <p><strong>Reservation Date:</strong> <?php echo e(format_date($reservation['reservation_date'])); ?></p>
                            <p><strong>Start:</strong> <?php echo e(format_datetime($reservation['start_time'])); ?></p>
                            <p><strong>End:</strong> <?php echo e(format_datetime($reservation['end_time'])); ?></p>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p class="empty-text">No study space activity yet.</p>
                <?php endif; ?>
            </div>

            <div class="panel">
                <div class="panel-header">
                    <h2>Book Borrowing History</h2>
                </div>

                <?php if ($borrowHistory && $borrowHistory->num_rows > 0): ?>
                    <?php while ($borrow = $borrowHistory->fetch_assoc()): ?>
                        <?php
                        $status = strtolower($borrow['status']);
                        $badgeClass = $status === 'borrowed' ? 'green' : 'beige';
                        ?>
                        <div class="mini-record">
                            <span class="badge <?php echo $badgeClass; ?>"><?php echo e($borrow['status']); ?></span>
                            <h3><?php echo e($borrow['title']); ?></h3>
                            <p><strong>Author:</strong> <?php echo e($borrow['author']); ?></p>
                            <p><strong>Category:</strong> <?php echo e($borrow['category']); ?></p>
                            <p><strong>Borrow Date:</strong> <?php echo e(format_date($borrow['borrow_date'])); ?></p>
                            <p><strong>Due Date:</strong> <?php echo e(format_date($borrow['due_date'])); ?></p>

                            <?php if (!empty($borrow['return_date'])): ?>
                                <p><strong>Return Date:</strong> <?php echo e(format_date($borrow['return_date'])); ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <p class="empty-text">No library activity yet.</p>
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