<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function require_login(): void
{
    if (!isset($_SESSION['student_db_id'])) {
        redirect('index.php');
    }
}

function get_current_student(mysqli $conn): ?array
{
    if (!isset($_SESSION['student_db_id'])) {
        return null;
    }

    $studentDbId = (int) $_SESSION['student_db_id'];

    $stmt = $conn->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
    $stmt->bind_param('i', $studentDbId);
    $stmt->execute();

    $student = $stmt->get_result()->fetch_assoc();

    return $student ?: null;
}

function ensure_valid_student(mysqli $conn): array
{
    require_login();

    $student = get_current_student($conn);

    if (!$student) {
        session_unset();
        session_destroy();
        redirect('index.php');
    }

    return $student;
}

function expire_reservations(mysqli $conn): void
{
    try {
        $conn->query("UPDATE reservations 
            SET status = 'Completed' 
            WHERE LOWER(status) = 'active' 
            AND end_time <= NOW()");

        $conn->query("UPDATE study_spaces s
            SET s.status = 'Available'
            WHERE NOT EXISTS (
                SELECT 1 
                FROM reservations r
                WHERE r.space_id = s.id
                AND LOWER(r.status) = 'active'
                AND r.end_time > NOW()
            )");
    } catch (mysqli_sql_exception $e) {
        return;
    }
}

function format_date(?string $date): string
{
    if (!$date) {
        return 'Not set';
    }

    return date('M d, Y', strtotime($date));
}

function format_datetime(?string $datetime): string
{
    if (!$datetime) {
        return 'Not set';
    }

    return date('M d, Y h:i A', strtotime($datetime));
}
?>