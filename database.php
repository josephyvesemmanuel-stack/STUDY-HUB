<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = 'localhost';
$username = 'root';
$password = '';
$database = 'studyhub_db';

try {
    $conn = new mysqli($host, $username, $password);
    $conn->set_charset('utf8mb4');

    $conn->query("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $conn->select_db($database);

    function column_exists(mysqli $conn, string $table, string $column): bool
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $column = $conn->real_escape_string($column);

        $result = $conn->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
        return $result && $result->num_rows > 0;
    }

    function add_column_if_missing(mysqli $conn, string $table, string $column, string $definition): void
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);

        if (!column_exists($conn, $table, $column)) {
            $conn->query("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }

    $conn->query("CREATE TABLE IF NOT EXISTS students (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id VARCHAR(30) NOT NULL UNIQUE,
        full_name VARCHAR(100) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");

    $conn->query("CREATE TABLE IF NOT EXISTS study_spaces (
        id INT AUTO_INCREMENT PRIMARY KEY,
        space_no INT NOT NULL UNIQUE,
        space_name VARCHAR(100) NOT NULL,
        location VARCHAR(150) NOT NULL DEFAULT 'Library Area',
        type VARCHAR(50) NOT NULL,
        capacity INT NOT NULL DEFAULT 1,
        description VARCHAR(255) NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'Available'
    ) ENGINE=InnoDB");

    if (column_exists($conn, 'study_spaces', 'name') && !column_exists($conn, 'study_spaces', 'space_name')) {
        $conn->query("ALTER TABLE study_spaces CHANGE `name` `space_name` VARCHAR(100) NOT NULL");
    }

    add_column_if_missing($conn, 'study_spaces', 'space_name', "VARCHAR(100) NOT NULL DEFAULT 'Study Space'");
    add_column_if_missing($conn, 'study_spaces', 'location', "VARCHAR(150) NOT NULL DEFAULT 'Library Area'");
    add_column_if_missing($conn, 'study_spaces', 'description', "VARCHAR(255) NULL");

    $conn->query("CREATE TABLE IF NOT EXISTS reservations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        space_id INT NOT NULL,
        reservation_date DATE NULL,
        start_time DATETIME NULL,
        end_time DATETIME NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(student_id),
        INDEX(space_id)
    ) ENGINE=InnoDB");

    if (column_exists($conn, 'reservations', 'student_db_id') && !column_exists($conn, 'reservations', 'student_id')) {
        $conn->query("ALTER TABLE reservations CHANGE `student_db_id` `student_id` INT NOT NULL");
    }

    add_column_if_missing($conn, 'reservations', 'student_id', "INT NOT NULL DEFAULT 0");
    add_column_if_missing($conn, 'reservations', 'reservation_date', "DATE NULL");
    add_column_if_missing($conn, 'reservations', 'start_time', "DATETIME NULL");
    add_column_if_missing($conn, 'reservations', 'end_time', "DATETIME NULL");

    $conn->query("UPDATE reservations SET reservation_date = CURDATE() WHERE reservation_date IS NULL");
    $conn->query("UPDATE reservations SET start_time = NOW() WHERE start_time IS NULL");
    $conn->query("UPDATE reservations SET end_time = DATE_ADD(start_time, INTERVAL 2 HOUR) WHERE end_time IS NULL");

    $conn->query("CREATE TABLE IF NOT EXISTS books (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(150) NOT NULL,
        author VARCHAR(100) NOT NULL,
        category VARCHAR(80) NOT NULL,
        total_copies INT NOT NULL DEFAULT 1,
        copies_available INT NOT NULL DEFAULT 1
    ) ENGINE=InnoDB");

    if (column_exists($conn, 'books', 'available_copies') && !column_exists($conn, 'books', 'copies_available')) {
        $conn->query("ALTER TABLE books CHANGE `available_copies` `copies_available` INT NOT NULL DEFAULT 1");
    }

    add_column_if_missing($conn, 'books', 'total_copies', "INT NOT NULL DEFAULT 1");
    add_column_if_missing($conn, 'books', 'copies_available', "INT NOT NULL DEFAULT 1");

    $conn->query("CREATE TABLE IF NOT EXISTS borrow_records (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        book_id INT NOT NULL,
        borrow_date DATE NULL,
        due_date DATE NULL,
        return_date DATE NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'Borrowed',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX(student_id),
        INDEX(book_id)
    ) ENGINE=InnoDB");

    if (column_exists($conn, 'borrow_records', 'student_db_id') && !column_exists($conn, 'borrow_records', 'student_id')) {
        $conn->query("ALTER TABLE borrow_records CHANGE `student_db_id` `student_id` INT NOT NULL");
    }

    if (column_exists($conn, 'borrow_records', 'borrowed_at') && !column_exists($conn, 'borrow_records', 'borrow_date')) {
        $conn->query("ALTER TABLE borrow_records CHANGE `borrowed_at` `borrow_date` DATE NULL");
    }

    if (column_exists($conn, 'borrow_records', 'returned_at') && !column_exists($conn, 'borrow_records', 'return_date')) {
        $conn->query("ALTER TABLE borrow_records CHANGE `returned_at` `return_date` DATE NULL");
    }

    add_column_if_missing($conn, 'borrow_records', 'student_id', "INT NOT NULL DEFAULT 0");
    add_column_if_missing($conn, 'borrow_records', 'borrow_date', "DATE NULL");
    add_column_if_missing($conn, 'borrow_records', 'due_date', "DATE NULL");
    add_column_if_missing($conn, 'borrow_records', 'return_date', "DATE NULL");

    $conn->query("UPDATE borrow_records SET borrow_date = CURDATE() WHERE borrow_date IS NULL");
    $conn->query("UPDATE borrow_records SET due_date = DATE_ADD(borrow_date, INTERVAL 7 DAY) WHERE due_date IS NULL");

    $studentCheck = $conn->query("SELECT COUNT(*) AS total FROM students");
    if ((int) $studentCheck->fetch_assoc()['total'] === 0) {
        $conn->query("INSERT INTO students (student_id, full_name) VALUES 
        ('2024-0015', 'Joseph Santos')");
    }

    $spaceCheck = $conn->query("SELECT COUNT(*) AS total FROM study_spaces");
    if ((int) $spaceCheck->fetch_assoc()['total'] === 0) {
        $conn->query("INSERT INTO study_spaces 
        (space_no, space_name, location, type, capacity, description, status) VALUES
        (1, 'Silent Study Pod A', 'Library 1st Floor', 'Individual', 1, 'Quiet private space for focused studying.', 'Available'),
        (2, 'Silent Study Pod B', 'Library 1st Floor', 'Individual', 1, 'Good for online class and reading.', 'Available'),
        (3, 'Group Study Room A', 'Library 2nd Floor', 'Group', 6, 'For group work and project meetings.', 'Available'),
        (4, 'Group Study Room B', 'Library 2nd Floor', 'Group', 8, 'Large room for group discussion.', 'Available'),
        (5, 'Computer Station A', 'E-Library Area', 'Computer', 1, 'Computer station for research.', 'Available'),
        (6, 'Computer Station B', 'E-Library Area', 'Computer', 1, 'Computer station with internet access.', 'Available'),
        (7, 'Discussion Room', 'Library 3rd Floor', 'Group', 4, 'Small room for academic discussion.', 'Available'),
        (8, 'Reading Table', 'Open Reading Area', 'Open Area', 4, 'Open table for casual studying.', 'Available')");
    }

    $bookCheck = $conn->query("SELECT COUNT(*) AS total FROM books");
    if ((int) $bookCheck->fetch_assoc()['total'] === 0) {
        $conn->query("INSERT INTO books 
        (title, author, category, total_copies, copies_available) VALUES
        ('Introduction to Java Programming', 'Y. Daniel Liang', 'Programming', 5, 5),
        ('Data Structures and Algorithms in Java', 'Robert Lafore', 'Programming', 4, 4),
        ('Database System Concepts', 'Abraham Silberschatz', 'Database', 3, 3),
        ('Operating System Concepts', 'Abraham Silberschatz', 'Operating Systems', 3, 3),
        ('Computer Networking: A Top-Down Approach', 'James Kurose', 'Networking', 2, 2),
        ('Clean Code', 'Robert C. Martin', 'Software Engineering', 3, 3),
        ('The Pragmatic Programmer', 'Andrew Hunt', 'Software Engineering', 2, 2),
        ('Web Development with PHP and MySQL', 'Luke Welling', 'Web Development', 4, 4)");
    }

} catch (mysqli_sql_exception $e) {
    die('Database setup failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
}
?>