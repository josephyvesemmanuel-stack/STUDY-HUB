<?php
session_start();
date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/functions.php';

if (isset($_SESSION['student_db_id'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$success = '';
$activeTab = 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = $_POST['form_mode'] ?? 'login';
    $studentId = trim($_POST['student_id'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');

    $activeTab = $mode === 'create' ? 'create' : 'login';

    if ($studentId === '' || $fullName === '') {
        $error = 'Please enter your Student ID and Full Name.';
    } elseif (preg_match('/\d/', $fullName)) {
        $error = 'Numbers are not allowed in the Full Name.';
    } elseif (!preg_match("/^[a-zA-Z .'-]+$/", $fullName)) {
        $error = 'Full Name can only contain letters, spaces, dot, apostrophe, and dash.';
    } else {
        if ($mode === 'login') {
            $stmt = $conn->prepare("SELECT * FROM students WHERE student_id = ? LIMIT 1");
            $stmt->bind_param('s', $studentId);
            $stmt->execute();
            $student = $stmt->get_result()->fetch_assoc();

            if (!$student) {
                $error = 'Account not found. Please create an account first.';
            } elseif (strcasecmp($student['full_name'], $fullName) !== 0) {
                $error = 'Student ID exists, but the Full Name does not match.';
            } else {
                $_SESSION['student_db_id'] = (int) $student['id'];
                header('Location: dashboard.php');
                exit;
            }
        }

        if ($mode === 'create') {
            $stmt = $conn->prepare("SELECT * FROM students WHERE student_id = ? LIMIT 1");
            $stmt->bind_param('s', $studentId);
            $stmt->execute();
            $existingStudent = $stmt->get_result()->fetch_assoc();

            if ($existingStudent) {
                $error = 'This Student ID already has an account. Please login instead.';
            } else {
                $stmt = $conn->prepare("INSERT INTO students (student_id, full_name) VALUES (?, ?)");
                $stmt->bind_param('ss', $studentId, $fullName);

                if ($stmt->execute()) {
                    $_SESSION['student_db_id'] = (int) $stmt->insert_id;
                    header('Location: dashboard.php');
                    exit;
                } else {
                    $error = 'Account creation failed. Please try again.';
                }
            }
        }
    }
}

$oldStudentId = e($_POST['student_id'] ?? '');
$oldFullName = e($_POST['full_name'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>StudyHub Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap');

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            min-height: 100vh;
            font-family: 'Inter', Arial, sans-serif;
            background:
                radial-gradient(circle at 20% 20%, rgba(255,255,255,0.25), transparent 28%),
                radial-gradient(circle at 85% 45%, rgba(214,235,202,0.9), transparent 35%),
                linear-gradient(135deg, #05271f, #155d3f 55%, #dce6d3);
            color: #05271f;
        }

        .login-wrapper {
            min-height: 100vh;
            width: min(1180px, 100%);
            margin: auto;
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            align-items: center;
            gap: 34px;
            padding: 34px;
        }

        .login-showcase {
            color: white;
            animation: fadeUp 0.6s ease both;
        }

        .login-pill {
            display: inline-block;
            padding: 10px 16px;
            border-radius: 999px;
            background: rgba(255,255,255,0.15);
            border: 1px solid rgba(255,255,255,0.28);
            font-weight: 800;
            margin-bottom: 18px;
        }

        .login-showcase h1 {
            font-size: clamp(42px, 7vw, 76px);
            line-height: 0.95;
            letter-spacing: -3px;
            margin-bottom: 18px;
        }

        .login-showcase p {
            max-width: 650px;
            color: rgba(255,255,255,0.9);
            font-size: 18px;
            line-height: 1.7;
        }

        .login-features {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 24px;
        }

        .login-features span {
            padding: 11px 15px;
            border-radius: 999px;
            background: rgba(255,255,255,0.16);
            font-weight: 800;
        }

        .login-card {
            background: rgba(255,255,255,0.95);
            border-radius: 28px;
            padding: 38px;
            box-shadow: 0 28px 70px rgba(0,0,0,0.25);
            text-align: center;
            animation: fadeUp 0.7s ease 0.1s both;
        }

        .login-logo {
            width: 84px;
            height: 84px;
            margin: 0 auto 18px;
            display: grid;
            place-items: center;
            border-radius: 24px;
            background: linear-gradient(135deg, #0b3f31, #246c47);
            color: white;
            font-size: 28px;
            font-weight: 900;
        }

        .login-card h2 {
            font-size: 34px;
            margin-bottom: 8px;
        }

        .login-card > p {
            color: #5e655f;
            margin-bottom: 20px;
            line-height: 1.5;
        }

        .account-tabs {
            width: 100%;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            background: #edf1ee;
            padding: 7px;
            border-radius: 16px;
            margin-bottom: 20px;
        }

        .tab-btn {
            min-height: 44px;
            border: none;
            border-radius: 12px;
            background: transparent;
            color: #0b3f31;
            font-weight: 900;
            cursor: pointer;
            font: inherit;
            transition: 0.2s ease;
        }

        .tab-btn.active {
            background: linear-gradient(135deg, #0b3f31, #246c47);
            color: white;
            box-shadow: 0 10px 22px rgba(11,63,49,0.22);
        }

        .login-error {
            background: #f5d4d1;
            color: #8f2f2a;
            padding: 13px;
            border-radius: 13px;
            margin-bottom: 16px;
            font-weight: 800;
            text-align: left;
        }

        .login-success {
            background: #ddf4e3;
            color: #17623e;
            padding: 13px;
            border-radius: 13px;
            margin-bottom: 16px;
            font-weight: 800;
            text-align: left;
        }

        .login-form {
            display: none;
            gap: 15px;
            text-align: left;
        }

        .login-form.active {
            display: grid;
            animation: fadeUp 0.25s ease both;
        }

        .form-group {
            display: grid;
            gap: 8px;
        }

        label {
            font-weight: 800;
            font-size: 14px;
        }

        input {
            width: 100%;
            min-height: 50px;
            padding: 0 15px;
            border: 1px solid #d9d8d1;
            border-radius: 13px;
            outline: none;
            font: inherit;
            background: white;
        }

        input:focus {
            border-color: #246c47;
            box-shadow: 0 0 0 4px rgba(36,108,71,0.14);
        }

        .submit-btn {
            min-height: 52px;
            border: none;
            border-radius: 13px;
            background: linear-gradient(135deg, #0b3f31, #246c47);
            color: white;
            font-weight: 900;
            cursor: pointer;
            font: inherit;
            transition: 0.2s ease;
            margin-top: 3px;
        }

        .submit-btn:hover,
        .tab-btn:hover {
            transform: translateY(-2px);
        }

        .form-note {
            color: #5e655f;
            font-size: 13px;
            line-height: 1.5;
            text-align: center;
            margin-top: 4px;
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

        @media (max-width: 850px) {
            .login-wrapper {
                grid-template-columns: 1fr;
                padding: 20px;
            }

            .login-showcase {
                display: none;
            }

            .login-card {
                padding: 28px 22px;
            }
        }
    </style>
</head>
<body>
    <main class="login-wrapper">
        <section class="login-showcase">
            <div class="login-pill">Study Space Tracker and Library System</div>
            <h1>Reserve. Borrow. Study smarter.</h1>
            <p>
                StudyHub helps students reserve study spaces, borrow books, return books,
                and monitor their activity in one simple dashboard.
            </p>

            <div class="login-features">
                <span>Study Spaces</span>
                <span>Library Books</span>
                <span>Activity Summary</span>
            </div>
        </section>

        <section class="login-card">
            <div class="login-logo">SH</div>
            <h2>Welcome back</h2>
            <p>Login or create your student account.</p>

            <div class="account-tabs">
                <button type="button" class="tab-btn <?php echo $activeTab === 'login' ? 'active' : ''; ?>" data-tab="login">
                    Login
                </button>
                <button type="button" class="tab-btn <?php echo $activeTab === 'create' ? 'active' : ''; ?>" data-tab="create">
                    Create Account
                </button>
            </div>

            <?php if ($error !== ''): ?>
                <div class="login-error"><?php echo e($error); ?></div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="login-success"><?php echo e($success); ?></div>
            <?php endif; ?>

            <form method="POST" autocomplete="off" class="login-form <?php echo $activeTab === 'login' ? 'active' : ''; ?>" id="loginForm">
                <input type="hidden" name="form_mode" value="login">

                <div class="form-group">
                    <label for="login_student_id">Student ID</label>
                    <input type="text" id="login_student_id" name="student_id" placeholder="Example: 2024-0015" value="<?php echo $activeTab === 'login' ? $oldStudentId : ''; ?>" required>
                </div>

                <div class="form-group">
                    <label for="login_full_name">Full Name</label>
                    <input type="text" id="login_full_name" name="full_name" placeholder="Example: Joseph Santos" value="<?php echo $activeTab === 'login' ? $oldFullName : ''; ?>" required>
                </div>

                <button type="submit" class="submit-btn">Login</button>

                <p class="form-note">Already created an account? Use this tab to login.</p>
            </form>

            <form method="POST" autocomplete="off" class="login-form <?php echo $activeTab === 'create' ? 'active' : ''; ?>" id="createForm">
                <input type="hidden" name="form_mode" value="create">

                <div class="form-group">
                    <label for="create_student_id">Student ID</label>
                    <input type="text" id="create_student_id" name="student_id" placeholder="Example: 2024-0015" value="<?php echo $activeTab === 'create' ? $oldStudentId : ''; ?>" required>
                </div>

                <div class="form-group">
                    <label for="create_full_name">Full Name</label>
                    <input type="text" id="create_full_name" name="full_name" placeholder="Example: Joseph Santos" value="<?php echo $activeTab === 'create' ? $oldFullName : ''; ?>" required>
                </div>

                <button type="submit" class="submit-btn">Create Account</button>

                <p class="form-note">Create your student account first before using StudyHub.</p>
            </form>
        </section>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const tabButtons = document.querySelectorAll('.tab-btn');
            const forms = document.querySelectorAll('.login-form');

            tabButtons.forEach(function (button) {
                button.addEventListener('click', function () {
                    const selectedTab = button.getAttribute('data-tab');

                    tabButtons.forEach(function (btn) {
                        btn.classList.remove('active');
                    });

                    forms.forEach(function (form) {
                        form.classList.remove('active');
                    });

                    button.classList.add('active');

                    if (selectedTab === 'login') {
                        document.getElementById('loginForm').classList.add('active');
                    }

                    if (selectedTab === 'create') {
                        document.getElementById('createForm').classList.add('active');
                    }
                });
            });

            function validateForm(formId, studentInputId, nameInputId) {
                const form = document.getElementById(formId);

                if (!form) {
                    return;
                }

                form.addEventListener('submit', function (event) {
                    const studentId = document.getElementById(studentInputId).value.trim();
                    const fullName = document.getElementById(nameInputId).value.trim();

                    if (studentId === '' || fullName === '') {
                        alert('Please fill in your Student ID and Full Name.');
                        event.preventDefault();
                        return;
                    }

                    if (/\d/.test(fullName)) {
                        alert('Numbers are not allowed in the Full Name.');
                        event.preventDefault();
                        return;
                    }

                    if (!/^[a-zA-Z .'-]+$/.test(fullName)) {
                        alert('Full Name can only contain letters, spaces, dot, apostrophe, and dash.');
                        event.preventDefault();
                    }
                });
            }

            validateForm('loginForm', 'login_student_id', 'login_full_name');
            validateForm('createForm', 'create_student_id', 'create_full_name');
        });
    </script>
</body>
</html>