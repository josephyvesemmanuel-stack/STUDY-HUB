<?php
session_start();
date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/functions.php';

$student = ensure_valid_student($conn);
$studentDbId = (int) $student['id'];

$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['borrow_book'])) {
        $bookId = (int) ($_POST['book_id'] ?? 0);

        $stmt = $conn->prepare("SELECT * FROM books WHERE id = ? LIMIT 1");
        $stmt->bind_param('i', $bookId);
        $stmt->execute();
        $book = $stmt->get_result()->fetch_assoc();

        if (!$book) {
            $_SESSION['error'] = 'Book not found.';
            header('Location: library.php');
            exit;
        }

        if ((int) $book['copies_available'] <= 0) {
            $_SESSION['error'] = 'No available copies for this book.';
            header('Location: library.php');
            exit;
        }

        $stmt = $conn->prepare("SELECT COUNT(*) AS total FROM borrow_records WHERE student_id = ? AND book_id = ? AND LOWER(status) = 'borrowed'");
        $stmt->bind_param('ii', $studentDbId, $bookId);
        $stmt->execute();
        $alreadyBorrowed = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);

        if ($alreadyBorrowed > 0) {
            $_SESSION['error'] = 'You already borrowed this book.';
            header('Location: library.php');
            exit;
        }

        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare("INSERT INTO borrow_records (student_id, book_id, borrow_date, due_date, status) VALUES (?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'Borrowed')");
            $stmt->bind_param('ii', $studentDbId, $bookId);
            $stmt->execute();

            $stmt = $conn->prepare("UPDATE books SET copies_available = GREATEST(copies_available - 1, 0) WHERE id = ?");
            $stmt->bind_param('i', $bookId);
            $stmt->execute();

            $conn->commit();
            $_SESSION['success'] = 'Book borrowed successfully. Please return it within 7 days.';
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $_SESSION['error'] = 'Failed to borrow book.';
        }

        header('Location: library.php');
        exit;
    }

    if (isset($_POST['return_book'])) {
        $borrowId = (int) ($_POST['borrow_id'] ?? 0);

        $stmt = $conn->prepare("SELECT * FROM borrow_records WHERE id = ? AND student_id = ? AND LOWER(status) = 'borrowed' LIMIT 1");
        $stmt->bind_param('ii', $borrowId, $studentDbId);
        $stmt->execute();
        $borrow = $stmt->get_result()->fetch_assoc();

        if (!$borrow) {
            $_SESSION['error'] = 'Borrow record not found.';
            header('Location: library.php');
            exit;
        }

        $bookId = (int) $borrow['book_id'];
        $conn->begin_transaction();

        try {
            $stmt = $conn->prepare("UPDATE borrow_records SET status = 'Returned', return_date = CURDATE() WHERE id = ?");
            $stmt->bind_param('i', $borrowId);
            $stmt->execute();

            $stmt = $conn->prepare("UPDATE books SET copies_available = copies_available + 1 WHERE id = ?");
            $stmt->bind_param('i', $bookId);
            $stmt->execute();

            $conn->commit();
            $_SESSION['success'] = 'Book returned successfully.';
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $_SESSION['error'] = 'Failed to return book.';
        }

        header('Location: library.php');
        exit;
    }
}

$search = trim($_GET['search'] ?? '');
$category = trim($_GET['category'] ?? '');

$whereParts = [];
$params = [];
$types = '';

if ($search !== '') {
    $whereParts[] = "(title LIKE ? OR author LIKE ? OR category LIKE ?)";
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}

if ($category !== '') {
    $whereParts[] = "category = ?";
    $params[] = $category;
    $types .= 's';
}

$whereSql = count($whereParts) > 0 ? 'WHERE ' . implode(' AND ', $whereParts) : '';

$sql = "SELECT * FROM books $whereSql ORDER BY title ASC";
$stmt = $conn->prepare($sql);

if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$books = $stmt->get_result();

$categories = $conn->query("SELECT DISTINCT category FROM books ORDER BY category ASC");

$borrowedRows = [];
$borrowedBookIds = [];

$stmt = $conn->prepare("SELECT br.*, b.title, b.author, b.category
    FROM borrow_records br
    INNER JOIN books b ON br.book_id = b.id
    WHERE br.student_id = ? AND LOWER(br.status) = 'borrowed'
    ORDER BY br.due_date ASC");
$stmt->bind_param('i', $studentDbId);
$stmt->execute();
$borrowedBooks = $stmt->get_result();

while ($row = $borrowedBooks->fetch_assoc()) {
    $borrowedBookIds[] = (int) $row['book_id'];
    $borrowedRows[] = $row;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Library System</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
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
        .page-heading,.panel{background:rgba(255,255,255,.94);border-radius:22px;box-shadow:var(--shadow)}.page-heading{padding:30px;margin-bottom:22px}.library-heading{display:flex;align-items:center;justify-content:space-between;gap:22px}.page-heading h1{font-size:clamp(28px,3vw,40px);margin-bottom:8px}.page-heading p{color:var(--muted);line-height:1.55}.eyebrow{display:inline-flex;margin-bottom:9px;color:var(--green2);font-weight:900;text-transform:uppercase;font-size:12px;letter-spacing:1.2px}
        .panel{padding:24px;margin-bottom:18px}.panel-header{display:flex;justify-content:space-between;align-items:center;gap:14px;margin-bottom:18px}.panel h2{font-size:24px}.soft-label{padding:8px 12px;border-radius:999px;background:#e9f6ec;color:var(--green);font-size:13px;font-weight:800}
        .book-row{display:grid;grid-template-columns:1fr auto;align-items:center;gap:22px;padding:18px;border:1px solid var(--border);border-radius:16px;margin-bottom:13px;background:linear-gradient(135deg,#fff,#fbfaf6);transition:.2s}.book-row:hover{transform:translateY(-3px)}.book-row h3{margin:10px 0 7px;font-size:19px}.book-row p,.empty-text{color:#4a504c;line-height:1.6}
        .badge{display:inline-flex;border-radius:999px;padding:7px 12px;text-transform:uppercase;font-weight:900;font-size:11px}.badge.green{background:#e4f7e9;color:#16603b}.badge.red{background:#f8dfdc;color:#93413b}.badge.beige{background:#f0eadf;color:#665b47}
        .btn,button{border:0;border-radius:12px;min-height:44px;padding:12px 17px;cursor:pointer;font-weight:900;display:inline-flex;align-items:center;justify-content:center;transition:.2s}.btn.primary,button[name=borrow_book]{background:linear-gradient(135deg,var(--green),var(--green2));color:#fff}.btn.light{background:#eef2ef;color:var(--dark)}.btn.danger,button[name=return_book]{background:var(--danger);color:var(--dangerText)}.btn.disabled,button:disabled{background:#e8e8e1;color:#777;cursor:not-allowed}.btn:hover,button:hover{transform:translateY(-2px)}button:disabled:hover{transform:none}
        .search-form{display:grid;grid-template-columns:minmax(220px,1fr) minmax(170px,.45fr) auto auto;gap:11px;width:min(720px,100%)}.search-form input,.search-form select{width:100%;min-height:48px;padding:0 15px;border:1px solid #d9d8d1;border-radius:13px;outline:0;background:#fff}.search-form input:focus,.search-form select:focus{border-color:var(--green2);box-shadow:0 0 0 4px rgba(36,108,71,.14)}
        .alert{padding:16px 18px;border-radius:14px;margin-bottom:18px;font-weight:800;box-shadow:var(--shadow)}.alert-success{background:var(--success);color:var(--successText)}.alert-error{background:var(--danger);color:var(--dangerText)}.sidebar-backdrop{display:none}
        @media(max-width:1100px){.library-heading{flex-direction:column;align-items:stretch}.search-form{width:100%}}@media(max-width:850px){.sidebar{transform:translateX(-110%);transition:.25s}.sidebar.show{transform:translateX(0)}.sidebar-backdrop.show{display:block;position:fixed;inset:0;background:rgba(0,0,0,.35);z-index:25}.main-content{margin-left:0;padding:18px}.menu-btn{display:grid;place-items:center}.book-row,.search-form{grid-template-columns:1fr}.book-row form,.book-row button{width:100%}}
    </style>
</head>
<body>
    <?php require_once __DIR__ . '/sidebar.php'; ?>

    <main class="main-content">
        <?php require_once __DIR__ . '/header.php'; ?>

        <section class="page-heading library-heading">
            <div>
                <span class="eyebrow">Library Shelf</span>
                <h1>Library System</h1>
                <p>Search, borrow, and return library books.</p>
            </div>

            <form method="GET" class="search-form">
                <input type="text" name="search" placeholder="Search title, author, or category" value="<?php echo e($search); ?>">

                <select name="category">
                    <option value="">All Categories</option>
                    <?php if ($categories && $categories->num_rows > 0): ?>
                        <?php while ($cat = $categories->fetch_assoc()): ?>
                            <option value="<?php echo e($cat['category']); ?>" <?php echo $category === $cat['category'] ? 'selected' : ''; ?>>
                                <?php echo e($cat['category']); ?>
                            </option>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </select>

                <button type="submit" class="btn primary">Search</button>
                <a href="library.php" class="btn light">Clear</a>
            </form>
        </section>

        <?php if ($success !== ''): ?>
            <div class="alert alert-success"><?php echo e($success); ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error"><?php echo e($error); ?></div>
        <?php endif; ?>

        <section class="panel">
            <div class="panel-header">
                <h2>Available Books</h2>
                <span class="soft-label">Borrow period: 7 days</span>
            </div>

            <?php if ($books && $books->num_rows > 0): ?>
                <?php while ($book = $books->fetch_assoc()): ?>
                    <?php
                    $bookId = (int) $book['id'];
                    $availableCopies = (int) $book['copies_available'];
                    $alreadyBorrowed = in_array($bookId, $borrowedBookIds, true);
                    ?>

                    <div class="book-row">
                        <div>
                            <?php if ($availableCopies > 0): ?>
                                <span class="badge green">Available</span>
                            <?php else: ?>
                                <span class="badge red">Unavailable</span>
                            <?php endif; ?>

                            <h3><?php echo e($book['title']); ?></h3>
                            <p><strong>Author:</strong> <?php echo e($book['author']); ?></p>
                            <p><strong>Category:</strong> <?php echo e($book['category']); ?></p>
                            <p><strong>Available Copies:</strong> <?php echo $availableCopies; ?> / <?php echo (int) $book['total_copies']; ?></p>
                        </div>

                        <form method="POST">
                            <input type="hidden" name="book_id" value="<?php echo $bookId; ?>">

                            <?php if ($alreadyBorrowed): ?>
                                <button type="button" class="btn disabled" disabled>Already Borrowed</button>
                            <?php elseif ($availableCopies > 0): ?>
                                <button type="submit" name="borrow_book" class="btn primary" data-confirm="Borrow this book for 7 days?">Borrow</button>
                            <?php else: ?>
                                <button type="button" class="btn disabled" disabled>No Copies</button>
                            <?php endif; ?>
                        </form>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p class="empty-text">No books found.</p>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2>My Borrowed Books</h2>
                <span class="soft-label"><?php echo count($borrowedRows); ?> active borrowed book/s</span>
            </div>

            <?php if (count($borrowedRows) > 0): ?>
                <?php foreach ($borrowedRows as $borrow): ?>
                    <div class="book-row">
                        <div>
                            <span class="badge beige">Borrowed</span>
                            <h3><?php echo e($borrow['title']); ?></h3>
                            <p><strong>Author:</strong> <?php echo e($borrow['author']); ?></p>
                            <p><strong>Borrow Date:</strong> <?php echo e(format_date($borrow['borrow_date'])); ?></p>
                            <p><strong>Due Date:</strong> <?php echo e(format_date($borrow['due_date'])); ?></p>
                        </div>

                        <form method="POST">
                            <input type="hidden" name="borrow_id" value="<?php echo (int) $borrow['id']; ?>">
                            <button type="submit" name="return_book" class="btn danger" data-confirm="Return this book now?">Return Book</button>
                        </form>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <p class="empty-text">You have no borrowed books.</p>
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