<?php
session_start();
date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/functions.php';

$student = ensure_valid_student($conn);
$studentDbId = (int) $student['id'];

expire_reservations($conn);

$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $spaceId = (int) ($_POST['space_id'] ?? 0);

    if (isset($_POST['reserve_space'])) {
        $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM reservations WHERE student_id = ? AND LOWER(status) = 'active' AND end_time > NOW()");
        $stmt->bind_param('i', $studentDbId);
        $stmt->execute();
        $activeCount = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);

        if ($activeCount > 0) {
            $_SESSION['error'] = 'You already have an active study space reservation.';
            header('Location: study_spaces.php');
            exit;
        }

        $stmt = $conn->prepare("SELECT * FROM study_spaces WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $spaceId);
        $stmt->execute();
        $space = $stmt->get_result()->fetch_assoc();

        if (!$space) {
            $_SESSION['error'] = 'Study space not found.';
            header('Location: study_spaces.php');
            exit;
        }

        if (strtolower($space['status']) !== 'available') {
            $_SESSION['error'] = 'This study space is not available.';
            header('Location: study_spaces.php');
            exit;
        }

        $startTime = date('Y-m-d H:i:s');
        $endTime = date('Y-m-d H:i:s', strtotime('+2 hours'));

        $stmt = $conn->prepare("INSERT INTO reservations (student_id, space_id, reservation_date, start_time, end_time, status) VALUES (?, ?, CURDATE(), ?, ?, 'Active')");
        $stmt->bind_param('iiss', $studentDbId, $spaceId, $startTime, $endTime);

        if ($stmt->execute()) {
            $stmt = $conn->prepare("UPDATE study_spaces SET status = 'Reserved' WHERE id = ?");
            $stmt->bind_param('i', $spaceId);
            $stmt->execute();

            $_SESSION['success'] = 'Study space reserved successfully for 2 hours.';
        } else {
            $_SESSION['error'] = 'Reservation failed. Please try again.';
        }

        header('Location: study_spaces.php');
        exit;
    }

    if (isset($_POST['cancel_reservation'])) {
        $stmt = $conn->prepare("SELECT * FROM reservations WHERE student_id = ? AND space_id = ? AND LOWER(status) = 'active' LIMIT 1");
        $stmt->bind_param('ii', $studentDbId, $spaceId);
        $stmt->execute();
        $reservation = $stmt->get_result()->fetch_assoc();

        if (!$reservation) {
            $_SESSION['error'] = 'Active reservation not found.';
            header('Location: study_spaces.php');
            exit;
        }

        $stmt = $conn->prepare("UPDATE reservations SET status = 'Cancelled' WHERE id = ?");
        $stmt->bind_param('i', $reservation['id']);

        if ($stmt->execute()) {
            $stmt = $conn->prepare("UPDATE study_spaces SET status = 'Available' WHERE id = ?");
            $stmt->bind_param('i', $spaceId);
            $stmt->execute();

            $_SESSION['success'] = 'Reservation cancelled successfully.';
        } else {
            $_SESSION['error'] = 'Failed to cancel reservation.';
        }

        header('Location: study_spaces.php');
        exit;
    }
}

$myActiveSpaces = [];
$stmt = $conn->prepare("SELECT space_id FROM reservations WHERE student_id = ? AND LOWER(status) = 'active' AND end_time > NOW()");
$stmt->bind_param('i', $studentDbId);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $myActiveSpaces[] = (int) $row['space_id'];
}

$spaces = $conn->query("SELECT * FROM study_spaces ORDER BY space_no ASC, id ASC");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Study Spaces</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
        /* same design as dashboard but included here */
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');
        :root{--dark:#05271f;--green:#0b3f31;--green2:#246c47;--cream:#eeece5;--muted:#5e655f;--border:#e8e6de;--danger:#f5d4d1;--dangerText:#8f2f2a;--success:#ddf4e3;--successText:#17623e;--shadow:0 18px 45px rgba(19,35,28,.10)}
        *{box-sizing:border-box;margin:0;padding:0}
        body{min-height:100vh;font-family:'Inter',Arial,sans-serif;background:radial-gradient(circle at top right,rgba(36,108,71,.18),transparent 35%),linear-gradient(135deg,#f8f6ee,var(--cream));color:var(--dark)}
        a{text-decoration:none;color:inherit}button,input,select{font-family:inherit}
        .sidebar{position:fixed;inset:0 auto 0 0;width:255px;min-height:100vh;background:linear-gradient(180deg,#082c22,#05271f);color:#fff;display:flex;flex-direction:column;padding:24px 14px;z-index:30}
        .brand{display:flex;align-items:center;gap:13px;margin-bottom:34px;padding:0 7px}.brand-icon{width:52px;height:52px;border-radius:18px;background:linear-gradient(135deg,#1e7a52,#8abd71);display:grid;place-items:center;font-weight:900}.brand h2{font-size:22px}.brand p{font-size:13px;opacity:.78}
        .nav-menu{display:grid;gap:9px}.nav-menu a{padding:14px 16px;border-radius:14px;font-weight:800;font-size:14px;color:rgba(255,255,255,.86);transition:.2s}.nav-menu a:hover,.nav-menu a.active{background:rgba(255,255,255,.14);color:#fff;transform:translateX(3px)}
        .logout-btn{margin-top:auto;background:#ffe3df;color:#852b24;padding:13px 18px;border-radius:14px;font-weight:900;text-align:center}
        .main-content{margin-left:255px;min-height:100vh;padding:24px 28px 48px}.topbar{min-height:66px;background:rgba(255,255,255,.92);border-radius:20px;padding:0 24px;display:flex;align-items:center;gap:16px;box-shadow:var(--shadow);margin-bottom:24px}.menu-btn{display:none;border:0;background:var(--green);color:white;width:42px;height:42px;border-radius:13px;font-size:18px;cursor:pointer}
        .topbar-label{color:var(--muted);font-size:13px;font-weight:700}.topbar-user strong{font-weight:900}.topbar-user span{color:var(--green2);font-weight:800;margin-left:8px}
        .page-heading,.space-card,.panel{background:rgba(255,255,255,.94);border-radius:22px;box-shadow:var(--shadow)}.page-heading{padding:30px;margin-bottom:22px}.page-heading-split{display:flex;align-items:center;justify-content:space-between;gap:22px}.page-heading h1{font-size:clamp(28px,3vw,40px);margin-bottom:8px}.page-heading p{color:var(--muted);line-height:1.55}.eyebrow{display:inline-flex;margin-bottom:9px;color:var(--green2);font-weight:900;text-transform:uppercase;font-size:12px;letter-spacing:1.2px}
        .space-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}.space-card{padding:23px;min-height:275px;transition:.2s}.space-card:hover{transform:translateY(-3px)}.space-top{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px}.space-number{width:46px;height:46px;display:grid;place-items:center;border-radius:15px;background:#f8f6ee;color:var(--green);font-weight:900}.space-card h2{margin:12px 0;font-size:22px}.space-card p,.empty-text{color:#4a504c;line-height:1.6}
        .badge{display:inline-flex;border-radius:999px;padding:7px 12px;text-transform:uppercase;font-weight:900;font-size:11px}.badge.green{background:#e4f7e9;color:#16603b}.badge.red{background:#f8dfdc;color:#93413b}.badge.beige{background:#f0eadf;color:#665b47}
        .btn,button{border:0;border-radius:12px;min-height:44px;padding:12px 17px;cursor:pointer;font-weight:900;display:inline-flex;align-items:center;justify-content:center;transition:.2s}.btn.primary,button[name=reserve_space]{background:linear-gradient(135deg,var(--green),var(--green2));color:#fff}.btn.light{background:#eef2ef;color:var(--dark)}.btn.danger,button[name=cancel_reservation]{background:var(--danger);color:var(--dangerText)}.btn.disabled,button:disabled{background:#e8e8e1;color:#777;cursor:not-allowed}.btn:hover,button:hover{transform:translateY(-2px)}button:disabled:hover{transform:none}
        .inline-actions{display:flex;flex-wrap:wrap;gap:10px;margin-top:18px}.alert{padding:16px 18px;border-radius:14px;margin-bottom:18px;font-weight:800;box-shadow:var(--shadow)}.alert-success{background:var(--success);color:var(--successText)}.alert-error{background:var(--danger);color:var(--dangerText)}.sidebar-backdrop{display:none}
        @media(max-width:1100px){.space-grid{grid-template-columns:repeat(2,1fr)}}@media(max-width:850px){.sidebar{transform:translateX(-110%);transition:.25s}.sidebar.show{transform:translateX(0)}.sidebar-backdrop.show{display:block;position:fixed;inset:0;background:rgba(0,0,0,.35);z-index:25}.main-content{margin-left:0;padding:18px}.menu-btn{display:grid;place-items:center}.space-grid,.page-heading-split{grid-template-columns:1fr}.page-heading-split{display:grid}}
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <main class="main-content">
        <?php require_once __DIR__ . '/header.php'; ?>

        <section class="page-heading page-heading-split">
            <div>
                <span class="eyebrow">Reserve Area</span>
                <h1>Study Spaces</h1>
                <p>Choose an available study area and reserve it for your study session.</p>
            </div>
            <a href="activity.php" class="btn light">View My Activity</a>
        </section>

        <?php if ($success !== ''): ?>
            <div class="alert alert-success"><?php echo e($success); ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?php echo e($error); ?></div>
        <?php endif; ?>

        <section class="space-grid">
            <?php if ($spaces && $spaces->num_rows > 0): ?>
                <?php while ($space = $spaces->fetch_assoc()): ?>
                    <?php
                    $spaceId = (int) $space['id'];
                    $status = $space['status'] ?? 'Available';
                    $isMine = in_array($spaceId, $myActiveSpaces, true);
                    ?>

                    <div class="space-card">
                        <div class="space-top">
                            <div class="space-number">#<?php echo e($space['space_no']); ?></div>

                            <?php if (strtolower($status) === 'available'): ?>
                                <span class="badge green">Available</span>
                            <?php elseif ($isMine): ?>
                                <span class="badge beige">Your Reservation</span>
                            <?php else: ?>
                                <span class="badge red">Reserved</span>
                            <?php endif; ?>
                        </div>

                        <h2><?php echo e($space['space_name']); ?></h2>
                        <p><strong>Location:</strong> <?php echo e($space['location']); ?></p>
                        <p><strong>Type:</strong> <?php echo e($space['type']); ?></p>
                        <p><strong>Capacity:</strong> <?php echo e($space['capacity']); ?> student/s</p>

                        <?php if (!empty($space['description'])): ?>
                            <p><?php echo e($space['description']); ?></p>
                        <?php endif; ?>

                        <form method="POST" class="inline-actions">
                            <input type="hidden" name="space_id" value="<?php echo $spaceId; ?>">

                            <?php if ($isMine): ?>
                                <button type="submit" name="cancel_reservation" class="btn danger" data-confirm="Cancel this reservation?">Cancel Reservation</button>
                            <?php elseif (strtolower($status) === 'available'): ?>
                                <button type="submit" name="reserve_space" class="btn primary" data-confirm="Reserve this study space for 2 hours?">Reserve Space</button>
                            <?php else: ?>
                                <button type="button" class="btn disabled" disabled>Not Available</button>
                            <?php endif; ?>
                        </form>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="panel">
                    <p class="empty-text">No study spaces found.</p>
                </div>
            <?php endif; ?>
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

            document.querySelectorAll('.alert').forEach(function (alertBox) {
                setTimeout(function () {
                    alertBox.style.opacity = '0';
                    alertBox.style.transition = '0.3s ease';
                    setTimeout(function () {
                        alertBox.remove();
                    }, 300);
                }, 4500);
            });
        });
    </script>
</body>
</html>