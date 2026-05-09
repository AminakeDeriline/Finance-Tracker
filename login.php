<?php
require_once 'connection.php';
session_start();

function redirectToLogin($message = '', $username = '') {
    $params = [];

    if ($message !== '') {
        $params['error'] = $message;
    }

    if ($username !== '') {
        $params['username'] = $username;
    }

    $query = $params ? '?' . http_build_query($params) : '';
    header('Location: login.html' . $query);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameOrEmail = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($usernameOrEmail === '' || $password === '') {
        redirectToLogin('Please enter both username/email and password.', $usernameOrEmail);
    } else {
        $sql = 'SELECT id, username, email, password_hash, currency FROM users WHERE username = ? OR email = ? LIMIT 1';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'ss', $usernameOrEmail, $usernameOrEmail);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_bind_result($stmt, $id, $dbUsername, $dbEmail, $hash, $dbCurrency);

        if (mysqli_stmt_fetch($stmt)) {
            mysqli_stmt_close($stmt);

            if (password_verify($password, $hash)) {
                $_SESSION['user_id'] = $id;
                $_SESSION['username'] = $dbUsername;
                $_SESSION['email'] = $dbEmail;
                $_SESSION['currency'] = $dbCurrency ?: 'FCFA';

                header('Location: Home.html');
                exit();
            }
        } else {
            mysqli_stmt_close($stmt);
        }

        redirectToLogin('Invalid login credentials. Please register first or check your username/email and password.', $usernameOrEmail);
    }
}

redirectToLogin();
