<?php
// Disable displaying errors in the browser and enable logging
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', 'error.log');

$servername = "localhost";
$username = "root";
$password = "";
$database = "cashbook";

// Create connection
$conn = new mysqli($servername, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Connection failed: ' . $conn->connect_error]);
    exit;
}

// Fetch distinct months for dropdown
$months_query = "
    SELECT DISTINCT DATE_FORMAT(created_at, '%Y-%m') as month FROM transactions
    UNION
    SELECT DISTINCT DATE_FORMAT(date, '%Y-%m') as month FROM cashbook2
    ORDER BY month DESC
";
$months_result = $conn->query($months_query);
$months = [];
if ($months_result) {
    while ($row = $months_result->fetch_assoc()) {
        $months[] = $row['month'];
    }
}

try {
    // Function to insert or update data into transactions (Transaction Form I)
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_transactions'])) {
        header('Content-Type: application/json');

        $id = isset($_POST['id']) && !empty($_POST['id']) ? intval($_POST['id']) : null;
        $details = trim($_POST['details'] ?? '');
        $joyce = floatval($_POST['joyce'] ?? 0.00);
        $service_fee = floatval($_POST['service_fee'] ?? 0.00);
        $insurance = floatval($_POST['insurance'] ?? 0.00);
        $regbook = floatval($_POST['regbook'] ?? 0.00);
        $project = floatval($_POST['project'] ?? 0.00);
        $top_up = floatval($_POST['top_up_paid'] ?? 0.00);
        $banking = floatval($_POST['banking'] ?? 0.00);
        $loan = floatval($_POST['loan'] ?? 0.00);
        $payment_time = intval($_POST['payment_time'] ?? 0);
        $int_1_5 = $loan * 0.015;
        $total_interest = $int_1_5 * $payment_time;
        $interest_20_percent = $total_interest * 0.20;
        $total = $joyce + $service_fee + $insurance + $regbook + $project + $top_up + $banking + $interest_20_percent;

        if (empty($details)) {
            echo json_encode(['status' => 'error', 'message' => 'Details field is required']);
            exit;
        }

        try {
            if ($id) {
                $stmt = $conn->prepare("UPDATE transactions SET details=?, joyce=?, service_fee=?, insurance=?, regbook=?, project=?, top_up=?, banking=?, loan=?, payment_time=?, int_1_5=?, total_interest=?, interest_20_percent=?, total=? WHERE id=?");
                if (!$stmt) {
                    throw new Exception('Prepare failed: ' . $conn->error);
                }
                $stmt->bind_param("sddddddddidddi", $details, $joyce, $service_fee, $insurance, $regbook, $project, $top_up, $banking, $loan, $payment_time, $int_1_5, $total_interest, $interest_20_percent, $total, $id);
            } else {
                $stmt = $conn->prepare("INSERT INTO transactions (details, joyce, service_fee, insurance, regbook, project, top_up, banking, loan, payment_time, int_1_5, total_interest, interest_20_percent, total, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
                if (!$stmt) {
                    throw new Exception('Prepare failed: ' . $conn->error);
                }
                $stmt->bind_param("sddddddddidddd", $details, $joyce, $service_fee, $insurance, $regbook, $project, $top_up, $banking, $loan, $payment_time, $int_1_5, $total_interest, $interest_20_percent, $total);
            }

            if ($stmt->execute()) {
                echo json_encode(['status' => 'success', 'message' => 'Transaction Form I submitted successfully']);
            } else {
                throw new Exception('Execute failed: ' . $stmt->error);
            }
            $stmt->close();
        } catch (Exception $e) {
            error_log('Transaction Form I Error: ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Failed to submit Transaction Form I: ' . $e->getMessage()]);
        }
        exit;
    }

    // Function to insert or update data into cashbook2 (Transaction Form II)
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_cashbook2'])) {
        header('Content-Type: application/json');

        $id = isset($_POST['id']) && !empty($_POST['id']) ? intval($_POST['id']) : null;
        $date = trim($_POST['date'] ?? '');
        $details = trim($_POST['details'] ?? '');
        $trs = intval($_POST['trs'] ?? 0);
        $fare = floatval($_POST['fare'] ?? 0.00);
        $from_bank = floatval($_POST['from_bank'] ?? 0.00);
        $top_up = floatval($_POST['top_up_given'] ?? 0.00);
        $bank_bf = floatval($_POST['bank_bf'] ?? 0.00);
        $x_mas = floatval($_POST['xmas'] ?? 0.00);
        $balance = floatval($_POST['top_up_balance'] ?? 0.00);

        if (empty($date) || empty($details)) {
            echo json_encode(['status' => 'error', 'message' => 'Date and Details fields are required']);
            exit;
        }

        try {
            if ($id) {
                $stmt = $conn->prepare("UPDATE cashbook2 SET date=?, details=?, trs=?, fare=?, from_bank=?, top_up=?, bank_bf=?, x_mas=?, balance=? WHERE id=?");
                if (!$stmt) {
                    throw new Exception('Prepare failed: ' . $conn->error);
                }
                $stmt->bind_param("ssidddddddi", $date, $details, $trs, $fare, $from_bank, $top_up, $bank_bf, $x_mas, $balance, $id);
            } else {
                $stmt = $conn->prepare("INSERT INTO cashbook2 (date, details, trs, fare, from_bank, top_up, bank_bf, x_mas, balance) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                if (!$stmt) {
                    throw new Exception('Prepare failed: ' . $conn->error);
                }
                $stmt->bind_param("ssidddddd", $date, $details, $trs, $fare, $from_bank, $top_up, $bank_bf, $x_mas, $balance);
            }

            if ($stmt->execute()) {
                echo json_encode(['status' => 'success', 'message' => 'Transaction Form II submitted successfully']);
            } else {
                throw new Exception('Execute failed: ' . $stmt->error);
            }
            $stmt->close();
        } catch (Exception $e) {
            error_log('Transaction Form II Error: ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Failed to submit Transaction Form II: ' . $e->getMessage()]);
        }
        exit;
    }

    // Function to insert or update data into cmpb (Transaction Form III)
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_cmpb'])) {
        header('Content-Type: application/json');

        $id = isset($_POST['id']) && !empty($_POST['id']) ? intval($_POST['id']) : null;
        $details = trim($_POST['details'] ?? '');
        $cash = floatval($_POST['cash'] ?? 0.00);
        $mpesa = floatval($_POST['mpesa'] ?? 0.00);
        $bpaybill = floatval($_POST['bpaybill'] ?? 0.00);
        $bank = floatval($_POST['bank'] ?? 0.00);
        $cmpb_total = $cash + $mpesa + $bpaybill + $bank;

        if (empty($details)) {
            echo json_encode(['status' => 'error', 'message' => 'Details field is required']);
            exit;
        }

        try {
            if ($id) {
                $stmt = $conn->prepare("UPDATE cmpb SET details=?, cash=?, mpesa=?, bpaybill=?, bank=?, cmpb_total=? WHERE id=?");
                if (!$stmt) {
                    throw new Exception('Prepare failed: ' . $conn->error);
                }
                $stmt->bind_param("sdddddi", $details, $cash, $mpesa, $bpaybill, $bank, $cmpb_total, $id);
            } else {
                $stmt = $conn->prepare("INSERT INTO cmpb (details, cash, mpesa, bpaybill, bank, cmpb_total, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                if (!$stmt) {
                    throw new Exception('Prepare failed: ' . $conn->error);
                }
                $stmt->bind_param("sddddd", $details, $cash, $mpesa, $bpaybill, $bank, $cmpb_total);
            }

            if ($stmt->execute()) {
                echo json_encode(['status' => 'success', 'message' => 'Transaction Form III submitted successfully']);
            } else {
                throw new Exception('Execute failed: ' . $stmt->error);
            }
            $stmt->close();
        } catch (Exception $e) {
            error_log('Transaction Form III Error: ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Failed to submit Transaction Form III: ' . $e->getMessage()]);
        }
        exit;
    }

    // Fetch initial data for display
    $cashbook2_data = $conn->query("SELECT * FROM cashbook2 ORDER BY date DESC");
    if ($cashbook2_data === false) {
        throw new Exception('Query failed: ' . $conn->error);
    }
    $transactions_data = $conn->query("SELECT * FROM transactions ORDER BY created_at DESC");
    if ($transactions_data === false) {
        throw new Exception('Query failed: ' . $conn->error);
    }
    $cmpb_data = $conn->query("SELECT * FROM cmpb ORDER BY created_at DESC");
    if ($cmpb_data === false) {
        throw new Exception('Query failed: ' . $conn->error);
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Financial System</title>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            background-color: #f4f7fa;
            margin: 0;
            padding: 20px;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: #fff;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        h2 {
            color: #333;
            margin-bottom: 20px;
            text-align: center;
        }
        .transaction-form {
            width: 100%;
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }
        .form-group {
            display: flex;
            flex-direction: column;
        }
        label {
            margin-bottom: 5px;
            color: #555;
        }
        input, button, select {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 5px;
            box-sizing: border-box;
        }
        input:focus, select:focus {
            outline: none;
            border-color: #4CAF50;
        }
        input[readonly] {
            background-color: #f0f0f0;
            cursor: not-allowed;
        }
        .button-container {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin: 20px 0;
        }
        button {
            background-color: #4CAF50;
            color: white;
            border: none;
            cursor: pointer;
            transition: background-color 0.3s;
            width: 120px;
            height: 40px;
            font-size: 14px;
            line-height: 1;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        button:hover {
            background-color: #45a049;
        }
        .calc-btn {
            background-color: #f0ad4e;
        }
        .calc-btn:hover {
            background-color: #ec971f;
        }
        .refresh-btn {
            background-color: #008CBA;
        }
        .refresh-btn:hover {
            background-color: #007bb5;
        }
        .impromptu-btn {
            background-color: #6b46c1;
        }
        .impromptu-btn:hover {
            background-color: #5a3da0;
        }
        .table-container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto;
            overflow-x: auto;
            max-height: 400px;
            overflow-y: auto;
            position: relative;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }
        th, td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
            white-space: nowrap;
        }
        th {
            background-color: #4CAF50;
            color: white;
            position: sticky;
            top: 0;
            z-index: 1;
        }
        tr:hover {
            background-color: #f5f5f5;
        }
        .action-btn {
            padding: 5px 10px;
            margin: 0 5px;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-size: 12px;
        }
        .edit-btn {
            background-color: #f0ad4e;
            color: white;
        }
        .edit-btn:hover {
            background-color: #ec971f;
        }
        .delete-btn {
            background-color: #f44336;
            color: white;
        }
        .delete-btn:hover {
            background-color: #da190b;
        }
        .action-buttons {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 20px;
            margin-top: 20px;
            width: 100%;
            max-width: 1000px;
            margin-left: auto;
            margin-right: auto;
        }
        .delete-all-btn {
            background-color: #f44336;
            width: 100%;
            max-width: 200px;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .delete-all-btn:hover {
            background-color: #da190b;
        }
        .print-btn {
            background-color: #008CBA;
            width: 100%;
            max-width: 200px;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .print-btn:hover {
            background-color: #007bb5;
        }
        .search-container {
            width: 100%;
            max-width: 1000px;
            margin: 0 auto 10px auto;
            text-align: center;
        }
        .search-container input[type="text"] {
            width: 100%;
            max-width: 300px;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            box-sizing: border-box;
        }
        .search-container input[type="text"]:focus {
            outline: none;
            border-color: #4CAF50;
        }
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 10px 20px;
            border-radius: 5px;
            color: white;
            font-weight: bold;
            z-index: 1000;
            display: none;
            max-width: 300px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.2);
        }
        .notification.success {
            background-color: #4CAF50;
        }
        .notification.error {
            background-color: #f44336;
        }
        .notification .close-btn {
            float: right;
            margin-left: 10px;
            cursor: pointer;
            font-size: 16px;
            line-height: 1;
        }
        .balance-container {
            width: 100%;
            max-width: 1000px;
            margin: 20px auto;
            padding: 15px;
            background-color: #f9f9f9;
            border-radius: 5px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        .balance-container p {
            margin: 5px 0;
            font-size: 16px;
        }
        .balance-container .balance {
            font-size: 18px;
            font-weight: bold;
            color: #4CAF50;
        }
    </style>
</head>
<body>
    <div class="notification" id="notification">
        <span id="notificationText"></span>
        <span class="close-btn" onclick="hideNotification()">×</span>
    </div>
    <div class="container">
        <h2>Transactions Form I</h2>
        <form class="transaction-form" id="transactionsForm">
            <input type="hidden" name="id" id="transactionId">
            <div class="form-group">
                <label for="details_transactions">Details</label>
                <input type="text" name="details" id="details_transactions" placeholder="Details" required>
            </div>
            <div class="form-group">
                <label for="joyce">Joyce</label>
                <input type="number" step="0.01" name="joyce" id="joyce" placeholder="Joyce" oninput="calculateTransactions()">
            </div>
            <div class="form-group">
                <label for="service_fee">Service Fee</label>
                <input type="number" step="0.01" name="service_fee" id="service_fee" placeholder="Service Fee" oninput="calculateTransactions()">
            </div>
            <div class="form-group">
                <label for="insurance">Insurance</label>
                <input type="number" step="0.01" name="insurance" id="insurance" placeholder="Insurance" oninput="calculateTransactions()">
            </div>
            <div class="form-group">
                <label for="regbook">Regbook</label>
                <input type="number" step="0.01" name="regbook" id="regbook" placeholder="Regbook" oninput="calculateTransactions()">
            </div>
            <div class="form-group">
                <label for="project">Project</label>
                <input type="number" step="0.01" name="project" id="project" placeholder="Project" oninput="calculateTransactions()">
            </div>
            <div class="form-group">
                <label for="top_up_paid">Top-up Paid</label>
                <input type="number" step="0.01" name="top_up_paid" id="top_up_paid" placeholder="Top-up Paid" oninput="calculateTransactions(); calculateCashbook2()">
            </div>
            <div class="form-group">
                <label for="banking">Banking</label>
                <input type="number" step="0.01" name="banking" id="banking" placeholder="Banking" oninput="calculateTransactions(); calculateCashbook2()">
            </div>
            <div class="form-group">
                <label for="loan">Loan</label>
                <input type="number" step="0.01" name="loan" id="loan" placeholder="Loan" oninput="calculateTransactions()">
            </div>
            <div class="form-group">
                <label for="payment_time">Payment Time (Months)</label>
                <input type="number" name="payment_time" id="payment_time" placeholder="Payment Time (Months)" oninput="calculateTransactions()">
            </div>
            <div class="form-group">
                <label for="int_1_5">INT 1.5%</label>
                <input type="number" step="0.01" name="int_1_5" id="int_1_5" placeholder="INT 1.5%" readonly>
            </div>
            <div class="form-group">
                <label for="total_interest">Total Interest</label>
                <input type="number" step="0.01" name="total_interest" id="total_interest" placeholder="Total Interest" readonly>
            </div>
            <div class="form-group">
                <label for="interest_20_percent">20% of Total Interest</label>
                <input type="number" step="0.01" name="interest_20_percent" id="interest_20_percent" placeholder="20% of Total Interest" readonly>
            </div>
            <div class="form-group">
                <label for="total">Total</label>
                <input type="number" step="0.01" name="total" id="total_transactions" placeholder="Total" readonly>
            </div>
        </form>

        <h2>Transaction Form II</h2>
        <form class="transaction-form" id="cashbook2Form">
            <input type="hidden" name="id" id="cashbook2Id">
            <div class="form-group">
                <label for="date">Date</label>
                <input type="date" name="date" id="date" required oninput="calculateCashbook2()">
            </div>
            <div class="form-group">
                <label for="details_cashbook2">Details</label>
                <input type="text" name="details" id="details_cashbook2" placeholder="Details" required>
            </div>
            <div class="form-group">
                <label for="trs">TRS</label>
                <input type="number" name="trs" id="trs" placeholder="TRS">
            </div>
            <div class="form-group">
                <label for="fare">Fare</label>
                <input type="number" step="0.01" name="fare" id="fare" placeholder="Fare" oninput="calculateCashbook2()">
            </div>
            <div class="form-group">
                <label for="from_bank">From Bank</label>
                <input type="number" step="0.01" name="from_bank" id="from_bank" placeholder="From Bank" oninput="calculateCashbook2()">
            </div>
            <div class="form-group">
                <label for="top_up_given">Top-up Given</label>
                <input type="number" step="0.01" name="top_up_given" id="top_up_given" placeholder="Top-up Given" oninput="calculateCashbook2()">
            </div>
            <div class="form-group">
                <label for="bank_bf">Bank BF</label>
                <input type="number" step="0.01" name="bank_bf" id="bank_bf" readonly>
            </div>
            <div class="form-group">
                <label for="xmas">Xmas</label>
                <input type="number" step="0.01" name="xmas" id="xmas" placeholder="Xmas" oninput="calculateCashbook2()">
            </div>
            <div class="form-group">
                <label for="total">Total</label>
                <input type="number" step="0.01" name="total" id="total_cashbook2" placeholder="Total" readonly>
            </div>
            <div class="form-group">
                <label for="top_up_balance">Top-up Balance</label>
                <input type="number" step="0.01" name="top_up_balance" id="top_up_balance" placeholder="Top-up Balance" readonly>
            </div>
        </form>

        <h2>Transaction Form III (CMPB)</h2>
        <form class="transaction-form" id="cmpbForm">
            <input type="hidden" name="id" id="cmpbId">
            <div class="form-group">
                <label for="details_cmpb">Details</label>
                <input type="text" name="details" id="details_cmpb" placeholder="Details" required>
            </div>
            <div class="form-group">
                <label for="cash">Cash</label>
                <input type="number" step="0.01" name="cash" id="cash" placeholder="Cash" oninput="calculateCmpb()">
            </div>
            <div class="form-group">
                <label for="mpesa">M-Pesa</label>
                <input type="number" step="0.01" name="mpesa" id="mpesa" placeholder="M-Pesa" oninput="calculateCmpb()">
            </div>
            <div class="form-group">
                <label for="bpaybill">B-Paybill</label>
                <input type="number" step="0.01" name="bpaybill" id="bpaybill" placeholder="B-Paybill" oninput="calculateCmpb()">
            </div>
            <div class="form-group">
                <label for="bank">Bank</label>
                <input type="number" step="0.01" name="bank" id="bank" placeholder="Bank" oninput="calculateCmpb()">
            </div>
            <div class="form-group">
                <label for="cmpb_total">CMPB Total</label>
                <input type="number" step="0.01" name="cmpb_total" id="cmpb_total" placeholder="CMPB Total" readonly>
            </div>
        </form>

        <div class="button-container">
            <button type="button" onclick="submitForms()">Submit</button>
            <button type="button" class="impromptu-btn" onclick="window.location.href='impromtu_payments.php'">Impromptu Payments</button>
            <button type="button" class="calc-btn" onclick="verifyForms()">Calculator</button>
            <button type="button" class="refresh-btn" onclick="refreshForms()">Refresh</button>
        </div>

        <h2>Top-up Balance</h2>
        <div class="search-container">
            <label for="monthSelect">Select Month: </label>
            <select id="monthSelect" onchange="fetchTotalsForMonth()">
                <option value="">All Months</option>
                <?php foreach ($months as $month) { ?>
                    <option value="<?php echo $month; ?>"><?php echo $month; ?></option>
                <?php } ?>
            </select>
        </div>
        <div class="balance-container" id="topUpBalanceContainer">
            <p>Total Top-up Paid (Form I): <span id="totalTopUpPaid">0.00</span></p>
            <p>Total Top-up Given (Form II): <span id="totalTopUpGiven">0.00</span></p>
            <p>Total Xmas (Form II): <span id="totalXmas">0.00</span></p>
            <p>Total Service Fee (Form I): <span id="totalServiceFee">0.00</span></p>
            <p>Total 20% Interest (Form I): <span id="total20PercentInterest">0.00</span></p>
            <p>Total CMPB (Form III): <span id="totalCmpb">0.00</span></p>
            <p class="balance">Top-up Balance (Given - Paid): <span id="topUpBalance">0.00</span></p>
        </div>

        <h2>Transaction Form II Records</h2>
        <div class="search-container">
            <input type="text" id="searchCashbook2" onkeyup="searchTable('searchCashbook2', 'cashbook2Table', 2)" placeholder="Search by Details...">
        </div>
        <div class="table-container">
            <table id="cashbook2Table">
                <thead>
                    <tr>
                        <th>ID</th><th>Date</th><th>Details</th><th>TRS</th><th>Fare</th>
                        <th>From Bank</th><th>Top-up Given</th><th>Top-up Balance</th>
                        <th>Bank BF</th><th>Xmas</th><th>Total</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="cashbook2TableBody">
                    <?php while ($row = $cashbook2_data->fetch_assoc()) {
                        $total = floatval($row['fare'] ?? 0.00) + floatval($row['from_bank'] ?? 0.00) + 
                                 floatval($row['top_up'] ?? 0.00) + floatval($row['bank_bf'] ?? 0.00) + 
                                 floatval($row['x_mas'] ?? 0.00);
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['id']); ?></td>
                            <td><?php echo htmlspecialchars($row['date']); ?></td>
                            <td><?php echo htmlspecialchars($row['details'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($row['trs']); ?></td>
                            <td><?php echo number_format(floatval($row['fare']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['from_bank']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['top_up']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['balance']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['bank_bf']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['x_mas']), 2); ?></td>
                            <td><?php echo number_format($total, 2); ?></td>
                            <td>
                                <button class="action-btn edit-btn" onclick='editCashbook2(<?php echo json_encode($row); ?>)'>Edit</button>
                                <button class="action-btn delete-btn" onclick="deleteCashbook2(<?php echo $row['id']; ?>)">Delete</button>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <div class="action-buttons">
            <button class="print-btn" onclick="printTable('cashbook2Table', 'Cashbook2 Records')">Print Transaction Form II</button>
            <button class="delete-all-btn" onclick="deleteAllCashbook2()">Delete All</button>
        </div>

        <h2>Transactions Form I Records</h2>
        <div class="search-container">
            <input type="text" id="searchTransactions" onkeyup="searchTable('searchTransactions', 'transactionsTable', 1)" placeholder="Search by Details...">
        </div>
        <div class="table-container">
            <table id="transactionsTable">
                <thead>
                    <tr>
                        <th>ID</th><th>Details</th><th>Joyce</th><th>Service Fee</th><th>Insurance</th>
                        <th>Regbook</th><th>Project</th><th>Top-up Paid</th><th>Banking</th>
                        <th>Loan</th><th>Payment Time</th><th>INT 1.5%</th><th>Total Interest</th>
                        <th>20% of Total Interest</th><th>Total</th><th>Created At</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="transactionsTableBody">
                    <?php while ($row = $transactions_data->fetch_assoc()) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['id']); ?></td>
                            <td><?php echo htmlspecialchars($row['details'] ?? ''); ?></td>
                            <td><?php echo number_format(floatval($row['joyce']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['service_fee']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['insurance']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['regbook']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['project']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['top_up']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['banking']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['loan']), 2); ?></td>
                            <td><?php echo htmlspecialchars($row['payment_time']); ?></td>
                            <td><?php echo number_format(floatval($row['int_1_5']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['total_interest']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['interest_20_percent']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['total']), 2); ?></td>
                            <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                            <td>
                                <button class="action-btn edit-btn" onclick='editTransaction(<?php echo json_encode($row); ?>)'>Edit</button>
                                <button class="action-btn delete-btn" onclick="deleteTransaction(<?php echo $row['id']; ?>)">Delete</button>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <div class="action-buttons">
            <button class="print-btn" onclick="printTable('transactionsTable', 'Transactions Records')">Print Transaction Form I</button>
            <button class="delete-all-btn" onclick="deleteAllTransactions()">Delete All</button>
        </div>

        <h2>Transaction Form III (CMPB) Records</h2>
        <div class="search-container">
            <input type="text" id="searchCmpb" onkeyup="searchTable('searchCmpb', 'cmpbTable', 1)" placeholder="Search by Details...">
        </div>
        <div class="table-container">
            <table id="cmpbTable">
                <thead>
                    <tr>
                        <th>ID</th><th>Details</th><th>Cash</th><th>M-Pesa</th><th>B-Paybill</th><th>Bank</th><th>CMPB Total</th><th>Created At</th><th>Actions</th>
                    </tr>
                </thead>
                <tbody id="cmpbTableBody">
                    <?php while ($row = $cmpb_data->fetch_assoc()) { ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['id']); ?></td>
                            <td><?php echo htmlspecialchars($row['details'] ?? ''); ?></td>
                            <td><?php echo number_format(floatval($row['cash']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['mpesa']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['bpaybill']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['bank']), 2); ?></td>
                            <td><?php echo number_format(floatval($row['cmpb_total']), 2); ?></td>
                            <td><?php echo htmlspecialchars($row['created_at']); ?></td>
                            <td>
                                <button class="action-btn edit-btn" onclick='editCmpb(<?php echo json_encode($row); ?>)'>Edit</button>
                                <button class="action-btn delete-btn" onclick="deleteCmpb(<?php echo $row['id']; ?>)">Delete</button>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <div class="action-buttons">
            <button class="print-btn" onclick="printTable('cmpbTable', 'CMPB Records')">Print Transaction Form III</button>
            <button class="delete-all-btn" onclick="deleteAllCmpb()">Delete All</button>
        </div>
    </div>

    <script>
        function showNotification(message, type) {
            const notification = document.getElementById('notification');
            const notificationText = document.getElementById('notificationText');
            notificationText.textContent = message;
            notification.className = `notification ${type}`;
            notification.style.display = 'block';
            setTimeout(hideNotification, 5000);
        }

        function hideNotification() {
            const notification = document.getElementById('notification');
            notification.style.display = 'none';
        }

        async function fetchTopUpBalance(month = '') {
            try {
                const url = month ? `fetch_financial_summary.php?month=${month}` : 'fetch_financial_summary.php';
                const response = await fetch(url);
                const data = await response.json();
                document.getElementById('totalTopUpPaid').textContent = parseFloat(data.total_top_up_paid).toFixed(2);
                document.getElementById('totalTopUpGiven').textContent = parseFloat(data.total_top_up_given).toFixed(2);
                document.getElementById('totalXmas').textContent = parseFloat(data.total_xmas).toFixed(2);
                document.getElementById('totalServiceFee').textContent = parseFloat(data.total_service_fee).toFixed(2);
                document.getElementById('total20PercentInterest').textContent = parseFloat(data.total_20_percent_interest).toFixed(2);
                document.getElementById('totalCmpb').textContent = parseFloat(data.total_cmpb).toFixed(2);
                document.getElementById('topUpBalance').textContent = parseFloat(data.top_up_balance).toFixed(2);
            } catch (error) {
                showNotification('Failed to update Top-up Balance: ' + error.message, 'error');
            }
        }

        async function fetchTransactions(month = '') {
            try {
                const url = month ? `fetch_transactions.php?month=${month}` : 'fetch_transactions.php';
                const response = await fetch(url);
                const data = await response.json();
                const tableBody = document.getElementById('transactionsTableBody');
                tableBody.innerHTML = '';
                data.forEach(row => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td>${row.id}</td>
                        <td>${row.details || ''}</td>
                        <td>${parseFloat(row.joyce).toFixed(2)}</td>
                        <td>${parseFloat(row.service_fee).toFixed(2)}</td>
                        <td>${parseFloat(row.insurance).toFixed(2)}</td>
                        <td>${parseFloat(row.regbook).toFixed(2)}</td>
                        <td>${parseFloat(row.project).toFixed(2)}</td>
                        <td>${parseFloat(row.top_up).toFixed(2)}</td>
                        <td>${parseFloat(row.banking).toFixed(2)}</td>
                        <td>${parseFloat(row.loan).toFixed(2)}</td>
                        <td>${row.payment_time}</td>
                        <td>${parseFloat(row.int_1_5).toFixed(2)}</td>
                        <td>${parseFloat(row.total_interest).toFixed(2)}</td>
                        <td>${parseFloat(row.interest_20_percent).toFixed(2)}</td>
                        <td>${parseFloat(row.total).toFixed(2)}</td>
                        <td>${row.created_at}</td>
                        <td>
                            <button class="action-btn edit-btn" onclick='editTransaction(${JSON.stringify(row)})'>Edit</button>
                            <button class="action-btn delete-btn" onclick="deleteTransaction(${row.id})">Delete</button>
                        </td>
                    `;
                    tableBody.appendChild(tr);
                });
            } catch (error) {
                showNotification('Failed to fetch transactions: ' + error.message, 'error');
            }
        }

        async function fetchCashbook2(month = '') {
            try {
                const url = month ? `fetch_cashbook2.php?month=${month}` : 'fetch_cashbook2.php';
                const response = await fetch(url);
                const data = await response.json();
                const tableBody = document.getElementById('cashbook2TableBody');
                tableBody.innerHTML = '';
                data.forEach(row => {
                    const total = parseFloat(row.fare) + parseFloat(row.from_bank) + 
                                  parseFloat(row.top_up) + parseFloat(row.bank_bf) + 
                                  parseFloat(row.x_mas);
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td>${row.id}</td>
                        <td>${row.date}</td>
                        <td>${row.details || ''}</td>
                        <td>${row.trs}</td>
                        <td>${parseFloat(row.fare).toFixed(2)}</td>
                        <td>${parseFloat(row.from_bank).toFixed(2)}</td>
                        <td>${parseFloat(row.top_up).toFixed(2)}</td>
                        <td>${parseFloat(row.balance).toFixed(2)}</td>
                        <td>${parseFloat(row.bank_bf).toFixed(2)}</td>
                        <td>${parseFloat(row.x_mas).toFixed(2)}</td>
                        <td>${total.toFixed(2)}</td>
                        <td>
                            <button class="action-btn edit-btn" onclick='editCashbook2(${JSON.stringify(row)})'>Edit</button>
                            <button class="action-btn delete-btn" onclick="deleteCashbook2(${row.id})">Delete</button>
                        </td>
                    `;
                    tableBody.appendChild(tr);
                });
            } catch (error) {
                showNotification('Failed to fetch cashbook2: ' + error.message, 'error');
            }
        }

        async function fetchCmpb(month = '') {
            try {
                const url = month ? `fetch_cmpb.php?month=${month}` : 'fetch_cmpb.php';
                const response = await fetch(url);
                const data = await response.json();
                const tableBody = document.getElementById('cmpbTableBody');
                tableBody.innerHTML = '';
                data.forEach(row => {
                    const tr = document.createElement('tr');
                    tr.innerHTML = `
                        <td>${row.id}</td>
                        <td>${row.details || ''}</td>
                        <td>${parseFloat(row.cash).toFixed(2)}</td>
                        <td>${parseFloat(row.mpesa).toFixed(2)}</td>
                        <td>${parseFloat(row.bpaybill).toFixed(2)}</td>
                        <td>${parseFloat(row.bank).toFixed(2)}</td>
                        <td>${parseFloat(row.cmpb_total).toFixed(2)}</td>
                        <td>${row.created_at}</td>
                        <td>
                            <button class="action-btn edit-btn" onclick='editCmpb(${JSON.stringify(row)})'>Edit</button>
                            <button class="action-btn delete-btn" onclick="deleteCmpb(${row.id})">Delete</button>
                        </td>
                    `;
                    tableBody.appendChild(tr);
                });
            } catch (error) {
                showNotification('Failed to fetch cmpb: ' + error.message, 'error');
            }
        }

        async function deleteTransaction(id) {
            if (!confirm('Are you sure you want to delete this transaction?')) return;
            try {
                const response = await fetch('delete_transaction.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({ id: id })
                });
                const data = await response.json();
                if (data.status === 'success') {
                    await fetchTransactions();
                    await fetchTopUpBalance();
                    showNotification('Transaction deleted successfully!', 'success');
                } else {
                    throw new Error(data.message);
                }
            } catch (error) {
                showNotification('Failed to delete transaction: ' + error.message, 'error');
            }
        }

        async function deleteCashbook2(id) {
            if (!confirm('Are you sure you want to delete this record?')) return;
            try {
                const response = await fetch('delete_cashbook2.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams({ id: id })
                });
                const data = await response.json();
                if (data.status === 'success') {
                    await fetchCashbook2();
                    await fetchTopUpBalance();
                    showNotification('Record deleted successfully!', 'success');
                } else {
                    throw new Error(data.message || 'Unknown error occurred');
                }
            } catch (error) {
                showNotification('Failed to delete record: ' + error.message, 'error');
            }
        }

        async function deleteCmpb(id) {
            if (!confirm('Are you sure you want to delete this CMPB record?')) return;
            try {
                const response = await fetch('delete_cmpb.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: id })
                });
                const data = await response.json();
                if (data.status === 'success') {
                    await fetchCmpb();
                    await fetchTopUpBalance();
                    showNotification('CMPB record deleted successfully!', 'success');
                } else {
                    throw new Error(data.message || 'Unknown error occurred');
                }
            } catch (error) {
                showNotification('Failed to delete CMPB record: ' + error.message, 'error');
            }
        }

        async function deleteAllTransactions() {
            if (!confirm('Are you sure you want to delete all transactions?')) return;
            try {
                const response = await fetch('delete_all_transactions.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' }
                });
                const data = await response.json();
                if (data.status === 'success') {
                    await fetchTransactions();
                    await fetchTopUpBalance();
                    showNotification('All transactions deleted successfully!', 'success');
                } else {
                    throw new Error(data.message);
                }
            } catch (error) {
                showNotification('Failed to delete all transactions: ' + error.message, 'error');
            }
        }

        async function deleteAllCashbook2() {
            if (!confirm('Are you sure you want to delete all records?')) return;
            try {
                const response = await fetch('delete_all_cashbook2.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' }
                });
                const data = await response.json();
                if (data.status === 'success') {
                    await fetchCashbook2();
                    await fetchTopUpBalance();
                    showNotification('All records deleted successfully!', 'success');
                } else {
                    throw new Error(data.message);
                }
            } catch (error) {
                showNotification('Failed to delete all records: ' + error.message, 'error');
            }
        }

        async function deleteAllCmpb() {
            if (!confirm('Are you sure you want to delete all CMPB records?')) return;
            try {
                const response = await fetch('delete_all_cmpb.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' }
                });
                const data = await response.json();
                if (data.status === 'success') {
                    await fetchCmpb();
                    await fetchTopUpBalance();
                    showNotification('All CMPB records deleted successfully!', 'success');
                } else {
                    throw new Error(data.message);
                }
            } catch (error) {
                showNotification('Failed to delete all CMPB records: ' + error.message, 'error');
            }
        }

        function editTransaction(row) {
            document.getElementById('transactionId').value = row.id;
            document.getElementById('details_transactions').value = row.details || '';
            document.getElementById('joyce').value = row.joyce;
            document.getElementById('service_fee').value = row.service_fee;
            document.getElementById('insurance').value = row.insurance;
            document.getElementById('regbook').value = row.regbook;
            document.getElementById('project').value = row.project;
            document.getElementById('top_up_paid').value = row.top_up;
            document.getElementById('banking').value = row.banking;
            document.getElementById('loan').value = row.loan;
            document.getElementById('payment_time').value = row.payment_time;
            document.getElementById('int_1_5').value = row.int_1_5;
            document.getElementById('total_interest').value = row.total_interest;
            document.getElementById('interest_20_percent').value = row.interest_20_percent;
            document.getElementById('total_transactions').value = row.total;
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        function editCashbook2(row) {
            document.getElementById('cashbook2Id').value = row.id;
            document.getElementById('date').value = row.date;
            document.getElementById('details_cashbook2').value = row.details || '';
            document.getElementById('trs').value = row.trs;
            document.getElementById('fare').value = row.fare;
            document.getElementById('from_bank').value = row.from_bank;
            document.getElementById('top_up_given').value = row.top_up;
            document.getElementById('bank_bf').value = row.bank_bf;
            document.getElementById('xmas').value = row.x_mas;
            document.getElementById('top_up_balance').value = row.balance;
            calculateCashbook2();
            window.scrollTo({ top: document.getElementById('cashbook2Form').offsetTop, behavior: 'smooth' });
        }

        function editCmpb(row) {
            document.getElementById('cmpbId').value = row.id;
            document.getElementById('details_cmpb').value = row.details || '';
            document.getElementById('cash').value = row.cash;
            document.getElementById('mpesa').value = row.mpesa;
            document.getElementById('bpaybill').value = row.bpaybill;
            document.getElementById('bank').value = row.bank;
            document.getElementById('cmpb_total').value = row.cmpb_total;
            calculateCmpb();
            window.scrollTo({ top: document.getElementById('cmpbForm').offsetTop, behavior: 'smooth' });
        }

        async function submitForms() {
            const transactionsForm = document.getElementById('transactionsForm');
            const cashbook2Form = document.getElementById('cashbook2Form');
            const cmpbForm = document.getElementById('cmpbForm');
            let hasTransactionsData = false;
            let hasCashbook2Data = false;
            let hasCmpbData = false;

            // Transaction Form I
            const transactionsFormData = new FormData(transactionsForm);
            transactionsFormData.append('submit_transactions', 'true');
            const transactionsDetails = document.getElementById('details_transactions').value.trim();
            if (transactionsDetails) {
                hasTransactionsData = Array.from(transactionsFormData.entries()).some(([key, value]) => 
                    key !== 'submit_transactions' && 
                    key !== 'id' && 
                    key !== 'details' && 
                    value !== '' && 
                    value !== '0' && 
                    value !== '0.00'
                );
                if (hasTransactionsData) {
                    try {
                        const response = await fetch('index.php', {
                            method: 'POST',
                            body: transactionsFormData
                        });
                        const text = await response.text();
                        const data = JSON.parse(text);
                        if (data.status === 'success') {
                            await fetchTransactions();
                            transactionsForm.reset();
                            document.getElementById('total_transactions').value = '';
                            document.getElementById('int_1_5').value = '';
                            document.getElementById('total_interest').value = '';
                            document.getElementById('interest_20_percent').value = '';
                            await fetchTopUpBalance();
                            showNotification('Transaction Form I submitted successfully!', 'success');
                        } else {
                            throw new Error(data.message || 'Submission failed');
                        }
                    } catch (error) {
                        showNotification('Error submitting Transaction Form I: ' + error.message, 'error');
                    }
                } else {
                    showNotification('Please enter meaningful data in Transaction Form I (beyond just Details).', 'error');
                }
            }

            // Transaction Form II
            const cashbook2FormData = new FormData(cashbook2Form);
            cashbook2FormData.append('submit_cashbook2', 'true');
            const cashbook2Details = document.getElementById('details_cashbook2').value.trim();
            if (cashbook2Form.querySelector('#date').value.trim() && cashbook2Details) {
                hasCashbook2Data = Array.from(cashbook2FormData.entries()).some(([key, value]) => 
                    key !== 'submit_cashbook2' && 
                    key !== 'id' && 
                    key !== 'date' && 
                    key !== 'details' && 
                    value !== '' && 
                    value !== '0' && 
                    value !== '0.00'
                );
                if (hasCashbook2Data) {
                    try {
                        const response = await fetch('index.php', {
                            method: 'POST',
                            body: cashbook2FormData
                        });
                        const text = await response.text();
                        const data = JSON.parse(text);
                        if (data.status === 'success') {
                            await fetchCashbook2();
                            cashbook2Form.reset();
                            document.getElementById('total_cashbook2').value = '';
                            document.getElementById('top_up_balance').value = '';
                            await fetchTopUpBalance();
                            showNotification('Transaction Form II submitted successfully!', 'success');
                        } else {
                            throw new Error(data.message || 'Submission failed');
                        }
                    } catch (error) {
                        showNotification('Error submitting Transaction Form II: ' + error.message, 'error');
                    }
                } else {
                    showNotification('Please enter meaningful data in Transaction Form II (beyond just Date and Details).', 'error');
                }
            }

            // Transaction Form III
            const cmpbFormData = new FormData(cmpbForm);
            cmpbFormData.append('submit_cmpb', 'true');
            const cmpbDetails = document.getElementById('details_cmpb').value.trim();
            if (cmpbDetails) {
                hasCmpbData = Array.from(cmpbFormData.entries()).some(([key, value]) => 
                    key !== 'submit_cmpb' && 
                    key !== 'id' && 
                    key !== 'details' && 
                    value !== '' && 
                    value !== '0' && 
                    value !== '0.00'
                );
                if (hasCmpbData) {
                    try {
                        const response = await fetch('index.php', {
                            method: 'POST',
                            body: cmpbFormData
                        });
                        const text = await response.text();
                        const data = JSON.parse(text);
                        if (data.status === 'success') {
                            await fetchCmpb();
                            cmpbForm.reset();
                            document.getElementById('cmpb_total').value = '';
                            await fetchTopUpBalance();
                            showNotification('Transaction Form III submitted successfully!', 'success');
                        } else {
                            throw new Error(data.message || 'Submission failed');
                        }
                    } catch (error) {
                        showNotification('Error submitting Transaction Form III: ' + error.message, 'error');
                    }
                } else {
                    showNotification('Please enter meaningful data in Transaction Form III (beyond just Details).', 'error');
                }
            }

            if (!hasTransactionsData && !hasCashbook2Data && !hasCmpbData) {
                showNotification('Please enter meaningful data in at least one form before submitting.', 'error');
            }
        }

        async function refreshForms() {
            document.getElementById('transactionsForm').reset();
            document.getElementById('total_transactions').value = '';
            document.getElementById('int_1_5').value = '';
            document.getElementById('total_interest').value = '';
            document.getElementById('interest_20_percent').value = '';
            document.getElementById('cashbook2Form').reset();
            document.getElementById('total_cashbook2').value = '';
            document.getElementById('top_up_balance').value = '';
            document.getElementById('cmpbForm').reset();
            document.getElementById('cmpb_total').value = '';
            await fetchTransactions();
            await fetchCashbook2();
            await fetchCmpb();
            await fetchTopUpBalance();
            showNotification('Forms refreshed successfully!', 'success');
        }

        async function fetchTotalsForMonth() {
            const month = document.getElementById('monthSelect').value;
            await fetchTopUpBalance(month);
            await fetchTransactions(month);
            await fetchCashbook2(month);
            await fetchCmpb(month);
        }

        function verifyForms() {
            const joyce = parseFloat(document.getElementById('joyce').value) || 0;
            const serviceFee = parseFloat(document.getElementById('service_fee').value) || 0;
            const insurance = parseFloat(document.getElementById('insurance').value) || 0;
            const regbook = parseFloat(document.getElementById('regbook').value) || 0;
            const project = parseFloat(document.getElementById('project').value) || 0;
            const topUpPaid = parseFloat(document.getElementById('top_up_paid').value) || 0;
            const banking = parseFloat(document.getElementById('banking').value) || 0;
            const loan = parseFloat(document.getElementById('loan').value) || 0;
            const paymentTime = parseFloat(document.getElementById('payment_time').value) || 0;

            const int_1_5 = loan * 0.015;
            const totalInterest = int_1_5 * paymentTime;
            const interest20Percent = totalInterest * 0.20;
            const transactionsTotal = joyce + serviceFee + insurance + regbook + project + topUpPaid + banking + interest20Percent;
            const displayedTransactionsTotal = parseFloat(document.getElementById('total_transactions').value) || 0;
            const displayedInt_15 = parseFloat(document.getElementById('int_1_5').value) || 0;
            const displayedTotalInterest = parseFloat(document.getElementById('total_interest').value) || 0;
            const displayedInterest20Percent = parseFloat(document.getElementById('interest_20_percent').value) || 0;

            const fare = parseFloat(document.getElementById('fare').value) || 0;
            const fromBank = parseFloat(document.getElementById('from_bank').value) || 0;
            const topUpGiven = parseFloat(document.getElementById('top_up_given').value) || 0;
            const xmas = parseFloat(document.getElementById('xmas').value) || 0;
            const topUpBalance = parseFloat(document.getElementById('top_up_balance').value) || 0;

            const bankBf = banking - fromBank;
            const cashbook2Total = fare + fromBank + topUpGiven + bankBf + xmas;

            const displayedBankBf = parseFloat(document.getElementById('bank_bf').value) || 0;
            const displayedCashbook2Total = parseFloat(document.getElementById('total_cashbook2').value) || 0;

            const cash = parseFloat(document.getElementById('cash').value) || 0;
            const mpesa = parseFloat(document.getElementById('mpesa').value) || 0;
            const bpaybill = parseFloat(document.getElementById('bpaybill').value) || 0;
            const bank = parseFloat(document.getElementById('bank').value) || 0;
            const cmpbTotal = cash + mpesa + bpaybill + bank;
            const displayedCmpbTotal = parseFloat(document.getElementById('cmpb_total').value) || 0;

            const breakdown = `
Transaction Form I Calculation Breakdown:
Details: ${document.getElementById('details_transactions').value || 'N/A'}
Joyce: ${joyce.toFixed(2)}
Service Fee: ${serviceFee.toFixed(2)}
Insurance: ${insurance.toFixed(2)}
Regbook: ${regbook.toFixed(2)}
Project: ${project.toFixed(2)}
Top-up Paid: ${topUpPaid.toFixed(2)}
Banking: ${banking.toFixed(2)}
Loan: ${loan.toFixed(2)}
Payment Time (Months): ${paymentTime}
INT 1.5% (1.5% of Loan): ${int_1_5.toFixed(2)}
Displayed INT 1.5%: ${displayedInt_15.toFixed(2)}
${int_1_5 === displayedInt_15 ? "✅ INT 1.5% matches!" : "❌ INT 1.5% does not match!"}
Total Interest (INT 1.5% * Payment Time): ${totalInterest.toFixed(2)}
Displayed Total Interest: ${displayedTotalInterest.toFixed(2)}
${totalInterest === displayedTotalInterest ? "✅ Total Interest matches!" : "❌ Total Interest does not match!"}
20% of Total Interest: ${interest20Percent.toFixed(2)}
Displayed 20% of Total Interest: ${displayedInterest20Percent.toFixed(2)}
${interest20Percent === displayedInterest20Percent ? "✅ 20% of Total Interest matches!" : "❌ 20% of Total Interest does not match!"}
------------------------
Calculated Total: ${transactionsTotal.toFixed(2)}
Displayed Total: ${displayedTransactionsTotal.toFixed(2)}
${transactionsTotal === displayedTransactionsTotal ? "✅ Totals match!" : "❌ Totals do not match!"}

------------------------

Transaction Form II Calculation Breakdown:
Details: ${document.getElementById('details_cashbook2').value || 'N/A'}
Date: ${document.getElementById('date').value || 'N/A'}
Fare: ${fare.toFixed(2)}
From Bank: ${fromBank.toFixed(2)}
Top-up Given: ${topUpGiven.toFixed(2)}
Bank BF (Banking from Form I - From Bank from Form II): ${bankBf.toFixed(2)}
Xmas: ${xmas.toFixed(2)}
Top-up Balance (Top-up Paid - Top-up Given): ${topUpBalance.toFixed(2)}
------------------------
Banking (from Transaction Form I): ${banking.toFixed(2)}
From Bank (from Transaction Form II): ${fromBank.toFixed(2)}
------------------------
Displayed Bank BF: ${displayedBankBf.toFixed(2)}
${bankBf === displayedBankBf ? "✅ Bank BF matches!" : "❌ Bank BF does not match!"}
------------------------
Calculated Total: ${cashbook2Total.toFixed(2)}
Displayed Total: ${displayedCashbook2Total.toFixed(2)}
${cashbook2Total === displayedCashbook2Total ? "✅ Totals match!" : "❌ Totals do not match!"}

------------------------

Transaction Form III Calculation Breakdown:
Details: ${document.getElementById('details_cmpb').value || 'N/A'}
Cash: ${cash.toFixed(2)}
M-Pesa: ${mpesa.toFixed(2)}
B-Paybill: ${bpaybill.toFixed(2)}
Bank: ${bank.toFixed(2)}
------------------------
Calculated CMPB Total: ${cmpbTotal.toFixed(2)}
Displayed CMPB Total: ${displayedCmpbTotal.toFixed(2)}
${cmpbTotal === displayedCmpbTotal ? "✅ CMPB Total matches!" : "❌ CMPB Total does not match!"}
            `;
            alert(breakdown);
        }

        function printTable(tableId, title) {
            const table = document.getElementById(tableId).outerHTML;
            const newWindow = window.open('', '', 'width=800,height=600');
            newWindow.document.write(`
                <html>
                <head><title>${title} - Print</title></head>
                <body>
                    <h1>${title} - ${new Date().toLocaleDateString()}</h1>
                    ${table}
                    <style>
                        table { width: 100%; border-collapse: collapse; }
                        th, td { padding: 10px; border: 1px solid #000; }
                        th { background-color: #4CAF50; color: white; }
                        .action-btn { display: none; }
                    </style>
                </body>
                </html>
            `);
            newWindow.document.close();
            newWindow.print();
        }

        function searchTable(inputId, tableId, columnIndex) {
            const input = document.getElementById(inputId);
            const filter = input.value.toLowerCase();
            const table = document.getElementById(tableId);
            const rows = table.getElementsByTagName("tr");

            for (let i = 1; i < rows.length; i++) {
                const cells = rows[i].getElementsByTagName("td");
                const value = cells[columnIndex].textContent || cells[columnIndex].innerText;
                if (value.toLowerCase().indexOf(filter) > -1) {
                    rows[i].style.display = "";
                } else {
                    rows[i].style.display = "none";
                }
            }
        }

        function calculateTransactions() {
            const joyce = parseFloat(document.getElementById('joyce').value) || 0;
            const serviceFee = parseFloat(document.getElementById('service_fee').value) || 0;
            const insurance = parseFloat(document.getElementById('insurance').value) || 0;
            const regbook = parseFloat(document.getElementById('regbook').value) || 0;
            const project = parseFloat(document.getElementById('project').value) || 0;
            const topUpPaid = parseFloat(document.getElementById('top_up_paid').value) || 0;
            const banking = parseFloat(document.getElementById('banking').value) || 0;
            const loan = parseFloat(document.getElementById('loan').value) || 0;
            const paymentTime = parseFloat(document.getElementById('payment_time').value) || 0;

            const int_1_5 = loan * 0.015;
            document.getElementById('int_1_5').value = int_1_5.toFixed(2);

            const totalInterest = int_1_5 * paymentTime;
            document.getElementById('total_interest').value = totalInterest.toFixed(2);

            const interest20Percent = totalInterest * 0.20;
            document.getElementById('interest_20_percent').value = interest20Percent.toFixed(2);

            const total = joyce + serviceFee + insurance + regbook + project + topUpPaid + banking + interest20Percent;
            document.getElementById('total_transactions').value = total.toFixed(2);
        }

        function calculateCashbook2() {
            const fare = parseFloat(document.getElementById('fare').value) || 0;
            const fromBank = parseFloat(document.getElementById('from_bank').value) || 0;
            const topUpGiven = parseFloat(document.getElementById('top_up_given').value) || 0;
            const xmas = parseFloat(document.getElementById('xmas').value) || 0;
            const topUpPaid = parseFloat(document.getElementById('top_up_paid').value) || 0;
            const banking = parseFloat(document.getElementById('banking').value) || 0;

            const topUpBalance = topUpPaid - topUpGiven;
            document.getElementById('top_up_balance').value = topUpBalance.toFixed(2);

            const bankBf = banking - fromBank;
            document.getElementById('bank_bf').value = bankBf.toFixed(2);

            const total = fare + fromBank + topUpGiven + bankBf + xmas;
            document.getElementById('total_cashbook2').value = total.toFixed(2);
        }

        function calculateCmpb() {
            const cash = parseFloat(document.getElementById('cash').value) || 0;
            const mpesa = parseFloat(document.getElementById('mpesa').value) || 0;
            const bpaybill = parseFloat(document.getElementById('bpaybill').value) || 0;
            const bank = parseFloat(document.getElementById('bank').value) || 0;

            const cmpbTotal = cash + mpesa + bpaybill + bank;
            document.getElementById('cmpb_total').value = cmpbTotal.toFixed(2);
        }

        window.onload = async function() {
            await fetchTransactions();
            await fetchCashbook2();
            await fetchCmpb();
            await fetchTopUpBalance();
        };
    </script>
</body>
</html>
<?php
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}

$conn->close();
?>