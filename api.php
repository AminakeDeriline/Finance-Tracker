<?php
require_once 'connection.php';
session_start();

header('Content-Type: application/json');

function respond($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data);
    exit();
}

function currentUserId() {
    if (empty($_SESSION['user_id'])) {
        respond(['ok' => false, 'error' => 'Please login first.'], 401);
    }

    return (int) $_SESSION['user_id'];
}

function requestData() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function fetchUser($connection, $userId) {
    $sql = 'SELECT username, email, currency, theme FROM users WHERE id = ? LIMIT 1';
    $stmt = mysqli_prepare($connection, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    if (!$user) {
        respond(['ok' => false, 'error' => 'User account not found.'], 404);
    }

    $_SESSION['username'] = $user['username'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['currency'] = $user['currency'] ?: 'FCFA';

    return [
        'username' => $user['username'],
        'email' => $user['email'],
        'currency' => $user['currency'] ?: 'FCFA',
        'theme' => $user['theme'] ?: 'dark'
    ];
}

function ensureDefaultSources($connection, $userId) {
    $countSql = 'SELECT COUNT(*) FROM income_sources WHERE user_id = ?';
    $stmt = mysqli_prepare($connection, $countSql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_bind_result($stmt, $count);
    mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);

    if ((int) $count > 0) {
        return;
    }

    $defaults = [
        ['Main Salary', 'Salary', 0],
        ['Cash Wallet', 'Other', 0]
    ];

    $insertSql = 'INSERT INTO income_sources (user_id, name, type, expected_amount) VALUES (?, ?, ?, ?)';
    foreach ($defaults as $source) {
        $stmt = mysqli_prepare($connection, $insertSql);
        $name = $source[0];
        $type = $source[1];
        $amount = (float) $source[2];
        mysqli_stmt_bind_param($stmt, 'issd', $userId, $name, $type, $amount);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }
}

function fetchSources($connection, $userId) {
    $sql = 'SELECT id, name, type, expected_amount FROM income_sources WHERE user_id = ? ORDER BY created_at ASC, id ASC';
    $stmt = mysqli_prepare($connection, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $sources = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $sources[] = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'type' => $row['type'],
            'expectedAmount' => (float) $row['expected_amount']
        ];
    }

    mysqli_stmt_close($stmt);
    return $sources;
}

function fetchTransactions($connection, $userId) {
    $sql = 'SELECT t.id, t.type, t.description, t.amount, t.income_source_id, COALESCE(s.name, "Deleted source") AS source_name,
                   t.category, t.transaction_date, t.account, t.payment_method, t.status, t.notes
            FROM transactions t
            LEFT JOIN income_sources s ON s.id = t.income_source_id
            WHERE t.user_id = ?
            ORDER BY t.transaction_date DESC, t.id DESC';
    $stmt = mysqli_prepare($connection, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $transactions = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $transactions[] = [
            'id' => (int) $row['id'],
            'type' => $row['type'],
            'description' => $row['description'],
            'amount' => (float) $row['amount'],
            'sourceId' => $row['income_source_id'] ? (int) $row['income_source_id'] : null,
            'sourceName' => $row['source_name'],
            'category' => $row['category'],
            'date' => $row['transaction_date'],
            'account' => $row['account'],
            'paymentMethod' => $row['payment_method'],
            'status' => $row['status'],
            'notes' => $row['notes'] ?: ''
        ];
    }

    mysqli_stmt_close($stmt);
    return $transactions;
}

function fetchBudgets($connection, $userId) {
    $sql = 'SELECT id, name, category, limit_amount, budget_month, alert_level FROM budgets WHERE user_id = ? ORDER BY id DESC';
    $stmt = mysqli_prepare($connection, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $budgets = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $budgets[] = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'category' => $row['category'],
            'limitAmount' => (float) $row['limit_amount'],
            'month' => $row['budget_month'],
            'alertLevel' => (int) $row['alert_level']
        ];
    }

    mysqli_stmt_close($stmt);
    return $budgets;
}

function fetchGoals($connection, $userId) {
    $sql = 'SELECT id, name, goal_type, target_amount, deadline, priority, description FROM goals WHERE user_id = ? ORDER BY id DESC';
    $stmt = mysqli_prepare($connection, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $userId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $goals = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $goalId = (int) $row['id'];
        $goals[] = [
            'id' => $goalId,
            'name' => $row['name'],
            'goalType' => $row['goal_type'],
            'targetAmount' => (float) $row['target_amount'],
            'deadline' => $row['deadline'],
            'priority' => $row['priority'],
            'description' => $row['description'] ?: '',
            'contributions' => fetchGoalContributions($connection, $goalId)
        ];
    }

    mysqli_stmt_close($stmt);
    return $goals;
}

function fetchGoalContributions($connection, $goalId) {
    $sql = 'SELECT id, amount, contribution_date, note FROM goal_contributions WHERE goal_id = ? ORDER BY id ASC';
    $stmt = mysqli_prepare($connection, $sql);
    mysqli_stmt_bind_param($stmt, 'i', $goalId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $contributions = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $contributions[] = [
            'id' => (int) $row['id'],
            'amount' => (float) $row['amount'],
            'date' => $row['contribution_date'],
            'note' => $row['note'] ?: ''
        ];
    }

    mysqli_stmt_close($stmt);
    return $contributions;
}

function bootstrap($connection, $userId) {
    ensureDefaultSources($connection, $userId);
    $user = fetchUser($connection, $userId);

    respond([
        'ok' => true,
        'user' => $user,
        'incomeSources' => fetchSources($connection, $userId),
        'transactions' => fetchTransactions($connection, $userId),
        'budgets' => fetchBudgets($connection, $userId),
        'goals' => fetchGoals($connection, $userId)
    ]);
}

$userId = currentUserId();
$action = $_GET['action'] ?? '';

if ($action === 'bootstrap') {
    bootstrap($connection, $userId);
}

$data = requestData();

switch ($action) {
    case 'update_profile':
        $username = trim($data['username'] ?? '');
        $email = trim($data['email'] ?? '');
        $currency = trim($data['currency'] ?? 'FCFA');

        if ($username === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            respond(['ok' => false, 'error' => 'Enter a valid username and email address.'], 422);
        }

        $checkSql = 'SELECT id FROM users WHERE (username = ? OR email = ?) AND id <> ? LIMIT 1';
        $stmt = mysqli_prepare($connection, $checkSql);
        mysqli_stmt_bind_param($stmt, 'ssi', $username, $email, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);

        if (mysqli_stmt_num_rows($stmt) > 0) {
            mysqli_stmt_close($stmt);
            respond(['ok' => false, 'error' => 'Username or email is already used by another account.'], 422);
        }

        mysqli_stmt_close($stmt);

        $sql = 'UPDATE users SET username = ?, email = ?, currency = ? WHERE id = ?';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'sssi', $username, $email, $currency, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'update_theme':
        $theme = ($data['theme'] ?? 'dark') === 'light' ? 'light' : 'dark';
        $sql = 'UPDATE users SET theme = ? WHERE id = ?';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'si', $theme, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'add_source':
        $name = trim($data['name'] ?? '');
        $type = trim($data['type'] ?? '');
        $expectedAmount = (float) ($data['expectedAmount'] ?? 0);

        if ($name === '' || $type === '') {
            respond(['ok' => false, 'error' => 'Source name and type are required.'], 422);
        }

        $sql = 'INSERT INTO income_sources (user_id, name, type, expected_amount) VALUES (?, ?, ?, ?)';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'issd', $userId, $name, $type, $expectedAmount);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'add_transaction':
        $type = $data['type'] === 'expense' ? 'expense' : 'income';
        $description = trim($data['description'] ?? '');
        $amount = (float) ($data['amount'] ?? 0);
        $sourceId = (int) ($data['sourceId'] ?? 0);
        $category = trim($data['category'] ?? '');
        $date = trim($data['date'] ?? '');
        $account = trim($data['account'] ?? '');
        $paymentMethod = trim($data['paymentMethod'] ?? '');
        $status = trim($data['status'] ?? '');
        $notes = trim($data['notes'] ?? '');

        if ($description === '' || $amount <= 0 || $sourceId <= 0 || $category === '' || $date === '') {
            respond(['ok' => false, 'error' => 'Complete the transaction form before saving.'], 422);
        }

        $checkSql = 'SELECT id FROM income_sources WHERE id = ? AND user_id = ?';
        $stmt = mysqli_prepare($connection, $checkSql);
        mysqli_stmt_bind_param($stmt, 'ii', $sourceId, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        if (mysqli_stmt_num_rows($stmt) === 0) {
            mysqli_stmt_close($stmt);
            respond(['ok' => false, 'error' => 'Select a valid income source.'], 422);
        }
        mysqli_stmt_close($stmt);

        $sql = 'INSERT INTO transactions (user_id, income_source_id, type, description, amount, category, transaction_date, account, payment_method, status, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'iissdssssss', $userId, $sourceId, $type, $description, $amount, $category, $date, $account, $paymentMethod, $status, $notes);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'clear_transactions':
        $sql = 'DELETE FROM transactions WHERE user_id = ?';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'clear_all':
        $tables = ['transactions', 'budgets', 'income_sources'];
        foreach ($tables as $table) {
            $sql = "DELETE FROM $table WHERE user_id = ?";
            $stmt = mysqli_prepare($connection, $sql);
            mysqli_stmt_bind_param($stmt, 'i', $userId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        $sql = 'DELETE FROM goals WHERE user_id = ?';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'add_budget':
        $name = trim($data['name'] ?? '');
        $category = trim($data['category'] ?? '');
        $limitAmount = (float) ($data['limitAmount'] ?? 0);
        $month = trim($data['month'] ?? '');
        $alertLevel = (int) ($data['alertLevel'] ?? 80);

        if ($name === '' || $category === '' || $limitAmount <= 0 || $month === '') {
            respond(['ok' => false, 'error' => 'Complete the budget form before saving.'], 422);
        }

        $sql = 'INSERT INTO budgets (user_id, name, category, limit_amount, budget_month, alert_level) VALUES (?, ?, ?, ?, ?, ?)';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'issdsi', $userId, $name, $category, $limitAmount, $month, $alertLevel);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'delete_budget':
        $budgetId = (int) ($data['id'] ?? 0);
        $sql = 'DELETE FROM budgets WHERE id = ? AND user_id = ?';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'ii', $budgetId, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'add_goal':
        $name = trim($data['name'] ?? '');
        $goalType = trim($data['goalType'] ?? '');
        $targetAmount = (float) ($data['targetAmount'] ?? 0);
        $deadline = trim($data['deadline'] ?? '');
        $priority = trim($data['priority'] ?? '');
        $description = trim($data['description'] ?? '');

        if ($name === '' || $goalType === '' || $targetAmount <= 0 || $deadline === '') {
            respond(['ok' => false, 'error' => 'Complete the goal form before saving.'], 422);
        }

        $sql = 'INSERT INTO goals (user_id, name, goal_type, target_amount, deadline, priority, description) VALUES (?, ?, ?, ?, ?, ?, ?)';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'issdsss', $userId, $name, $goalType, $targetAmount, $deadline, $priority, $description);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'delete_goal':
        $goalId = (int) ($data['id'] ?? 0);
        $sql = 'DELETE FROM goals WHERE id = ? AND user_id = ?';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'ii', $goalId, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    case 'add_contribution':
        $goalId = (int) ($data['goalId'] ?? 0);
        $amount = (float) ($data['amount'] ?? 0);
        $note = trim($data['note'] ?? '');
        $date = date('Y-m-d');

        if ($goalId <= 0 || $amount <= 0) {
            respond(['ok' => false, 'error' => 'Enter a contribution amount greater than zero.'], 422);
        }

        $checkSql = 'SELECT id FROM goals WHERE id = ? AND user_id = ?';
        $stmt = mysqli_prepare($connection, $checkSql);
        mysqli_stmt_bind_param($stmt, 'ii', $goalId, $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_store_result($stmt);
        if (mysqli_stmt_num_rows($stmt) === 0) {
            mysqli_stmt_close($stmt);
            respond(['ok' => false, 'error' => 'Goal not found.'], 404);
        }
        mysqli_stmt_close($stmt);

        $sql = 'INSERT INTO goal_contributions (goal_id, amount, contribution_date, note) VALUES (?, ?, ?, ?)';
        $stmt = mysqli_prepare($connection, $sql);
        mysqli_stmt_bind_param($stmt, 'idss', $goalId, $amount, $date, $note);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        bootstrap($connection, $userId);
        break;

    default:
        respond(['ok' => false, 'error' => 'Unknown action.'], 404);
}
