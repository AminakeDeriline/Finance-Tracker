<?php
require_once 'connection.php';
session_start();

$registerError = '';
$registerSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirmPassword'] ?? '';
    $country = trim($_POST['countryName'] ?? $_POST['country'] ?? '');
    $countryCode = trim($_POST['country_code'] ?? $_POST['country'] ?? '');
    $currency = trim($_POST['currency'] ?? 'FCFA');

    if ($username === '' || $email === '' || $password === '' || $confirmPassword === '') {
        $registerError = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $registerError = 'Please enter a valid email address.';
    } elseif ($password !== $confirmPassword) {
        $registerError = 'Passwords do not match.';
    } else {
        $checkSql = 'SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1';
        $stmt = mysqli_prepare($connection, $checkSql);
        mysqli_stmt_bind_param($stmt, 'ss', $username, $email);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        if (mysqli_stmt_num_rows($stmt) > 0) {
            $registerError = 'User already exists with the same username or email.';
        } else {
            mysqli_stmt_close($stmt);
            $stmt = null;

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $insertSql = 'INSERT INTO users (username, email, password_hash, country, country_code, currency) VALUES (?, ?, ?, ?, ?, ?)';
            $insertStmt = mysqli_prepare($connection, $insertSql);
            mysqli_stmt_bind_param($insertStmt, 'ssssss', $username, $email, $hash, $country, $countryCode, $currency);

            if (mysqli_stmt_execute($insertStmt)) {
                $_SESSION['user_id'] = mysqli_insert_id($connection);
                $_SESSION['username'] = $username;
                $_SESSION['email'] = $email;
                $_SESSION['currency'] = $currency;

                header('Location: Home.html');
                exit();
            } else {
                $registerError = 'Registration failed. Please try again later.';
            }

            mysqli_stmt_close($insertStmt);
        }

        if ($stmt) {
            mysqli_stmt_close($stmt);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register | SpendWise</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; min-height: 100vh; background: #eef5f0; color: #1a1a1a; }
        .page { max-width: 720px; margin: 36px auto; padding: 22px; }
        .card { background: #ffffff; border: 1px solid #d5ded8; border-radius: 12px; padding: 28px; box-shadow: 0 18px 40px rgba(0,0,0,0.08); }
        h1 { margin-top: 0; }
        .form-grid { display: grid; gap: 14px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .form-grid .full { grid-column: 1 / -1; }
        label { display: block; margin-bottom: 6px; font-weight: 600; }
        input, select { width: 100%; padding: 11px 12px; border: 1px solid #cbd5dd; border-radius: 8px; }
        .btn-primary { display: inline-flex; align-items: center; justify-content: center; padding: 12px 18px; border: none; border-radius: 8px; background: #2fb463; color: white; cursor: pointer; }
        .message { margin: 18px 0 0; padding: 14px; border-radius: 10px; }
        .message.error { background: #ffe3e3; color: #9b1c1c; }
        .message.success { background: #def7e0; color: #1d6b28; }
        .note { margin-top: 18px; color: #4d5867; font-size: 0.95rem; }
        @media (max-width: 660px) { .form-grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="page">
        <div class="card">
            <h1>Create a SpendWise account</h1>
            <?php if ($registerError): ?>
                <div class="message error"><?php echo htmlspecialchars($registerError); ?></div>
            <?php elseif ($registerSuccess): ?>
                <div class="message success"><?php echo $registerSuccess; ?></div>
            <?php endif; ?>

            <form action="register.php" method="post">
                <div class="form-grid">
                    <div>
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">
                    </div>
                    <div>
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                    </div>
                    <div>
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" required>
                    </div>
                    <div>
                        <label for="confirmPassword">Confirm password</label>
                        <input type="password" id="confirmPassword" name="confirmPassword" required>
                    </div>
                    <div class="full">
                        <label for="country">Country</label>
                        <input type="text" id="country" name="country" required value="<?php echo isset($_POST['country']) ? htmlspecialchars($_POST['country']) : ''; ?>" placeholder="Cameroon">
                    </div>
                    <div>
                        <label for="country_code">Country code</label>
                        <input type="text" id="country_code" name="country_code" maxlength="2" required value="<?php echo isset($_POST['country_code']) ? htmlspecialchars($_POST['country_code']) : ''; ?>" placeholder="CM">
                    </div>
                    <div>
                        <label for="currency">Currency</label>
                        <input type="text" id="currency" name="currency" required value="<?php echo isset($_POST['currency']) ? htmlspecialchars($_POST['currency']) : 'FCFA'; ?>" placeholder="FCFA">
                    </div>
                </div>

                <button type="submit" class="btn-primary">Create Account</button>
            </form>
            <p class="note">Already registered? <a href="login.html">Login here</a>.</p>
        </div>
    </div>
</body>
</html>
