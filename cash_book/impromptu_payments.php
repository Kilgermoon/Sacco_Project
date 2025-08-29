<?php
// Disable displaying errors in the browser and enable logging
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', 'error.log');

// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "cashbook";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Connection failed: ' . $conn->connect_error]);
    exit;
}

try {
    // Handle form submission
    if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit'])) {
        header('Content-Type: application/json');

        $date = trim($_POST['date'] ?? '');
        $serial_no = trim($_POST['serial_no'] ?? '');
        $details = trim($_POST['details'] ?? '');
        $group = trim($_POST['group'] ?? '');
        $mpesa = floatval($_POST['mpesa'] ?? 0.00);
        $paybill = floatval($_POST['paybill'] ?? 0.00);

        if (empty($date) || empty($serial_no) || empty($details) || empty($group)) {
            echo json_encode(['status' => 'error', 'message' => 'Date, S/No, Details, and Group are required']);
            exit;
        }

        try {
            $stmt = $conn->prepare("INSERT INTO impromtu_payments (date, serial_no, details, group_name, mpesa, paybill, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
            if (!$stmt) {
                throw new Exception('Prepare failed: ' . $conn->error);
            }
            $stmt->bind_param("ssssdd", $date, $serial_no, $details, $group, $mpesa, $paybill);

            if ($stmt->execute()) {
                echo json_encode(['status' => 'success', 'message' => 'Record added successfully']);
            } else {
                throw new Exception('Execute failed: ' . $stmt->error);
            }
            $stmt->close();
        } catch (Exception $e) {
            error_log('Impromptu Payments Error: ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => 'Failed to add record: ' . $e->getMessage()]);
        }
        exit;
    }

    // Fetch all records
    $result = $conn->query("SELECT * FROM impromtu_payments ORDER BY date DESC");
    if ($result === false) {
        throw new Exception('Query failed: ' . $conn->error);
    }

    // Calculate totals for Mpesa and Paybill
    $total_mpesa = 0;
    $total_paybill = 0;
    $result_totals = $conn->query("SELECT SUM(mpesa) AS total_mpesa, SUM(paybill) AS total_paybill FROM impromtu_payments");
    if ($result_totals === false) {
        throw new Exception('Totals query failed: ' . $conn->error);
    }
    if ($result_totals->num_rows > 0) {
        $row_totals = $result_totals->fetch_assoc();
        $total_mpesa = floatval($row_totals['total_mpesa'] ?? 0);
        $total_paybill = floatval($row_totals['total_paybill'] ?? 0);
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Impromptu Payments</title>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            background-color: #f4f7fa;
            margin: 0;
            padding: 20px;
        }
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: #fff;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        h1, h2 {
            color: #333;
            margin-bottom: 20px;
            text-align: center;
        }
        .transaction-form {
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
        input, button {
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 5px;
            box-sizing: border-box;
        }
        input:focus {
            outline: none;
            border-color: #4CAF50;
        }
        input[readonly] {
            background-color: #f0f0f0;
            cursor: not-allowed;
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
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 20px auto;
        }
        button:hover {
            background-color: #45a049;
        }
        .table-container {
            width: 100%;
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
    </style>
</head>
<body>
    <div class="notification" id="notification">
        <span id="notificationText"></span>
        <span class="close-btn" onclick="hideNotification()">×</span>
    </div>
    <div class="container">
        <h1>Impromptu Payments</h1>
        <form id="impromptuForm" class="transaction-form">
            <div class="form-group">
                <label for="date">Date</label>
                <input type="date" id="date" name="date" required>
            </div>
            <div class="form-group">
                <label for="serial_no">S/No</label>
                <input type="text" id="serial_no" name="serial_no" required>
            </div>
            <div class="form-group">
                <label for="details">Details</label>
                <input type="text" id="details" name="details" required>
            </div>
            <div class="form-group">
                <label for="group">Group</label>
                <input type="text" id="group" name="group" required>
            </div>
            <div class="form-group">
                <label for="mpesa">Mpesa</label>
                <input type="number" id="mpesa" name="mpesa" step="0.01" required>
            </div>
            <div class="form-group">
                <label for="paybill">Paybill</label>
                <input type="number" id="paybill" name="paybill" step="0.01" required>
            </div>
            <button type="submit" name="submit" value="true">Submit</button>
        </form>

        <h2>Transaction Records</h2>
        <div class="table-container">
            <table id="impromptuTable">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>S/No</th>
                        <th>Details</th>
                        <th>Group</th>
                        <th>Mpesa</th>
                        <th>Paybill</th>
                    </tr>
                </thead>
                <tbody id="impromptuTableBody">
                    <?php if ($result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['date']); ?></td>
                                <td><?php echo htmlspecialchars($row['serial_no']); ?></td>
                                <td><?php echo htmlspecialchars($row['details'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($row['group_name']); ?></td>
                                <td><?php echo number_format(floatval($row['mpesa']), 2); ?></td>
                                <td><?php echo number_format(floatval($row['paybill']), 2); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="text-center">No records found</td></tr>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="font-bold">
                        <td colspan="4" class="text-right">Total:</td>
                        <td><?php echo number_format($total_mpesa, 2); ?></td>
                        <td><?php echo number_format($total_paybill, 2); ?></td>
                    </tr>
                </tfoot>
            </table>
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

        document.getElementById('impromptuForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            formData.append('submit', 'true');

            try {
                const response = await fetch('impromptu_payments.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                if (data.status === 'success') {
                    showNotification(data.message, 'success');
                    this.reset();
                    // Refresh table
                    const tableResponse = await fetch('impromptu_payments.php');
                    const html = await tableResponse.text();
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(html, 'text/html');
                    const newTableBody = doc.querySelector('#impromptuTableBody');
                    const newTableFoot = doc.querySelector('#impromptuTable tfoot');
                    document.getElementById('impromptuTableBody').innerHTML = newTableBody.innerHTML;
                    document.querySelector('#impromptuTable tfoot').innerHTML = newTableFoot.innerHTML;
                } else {
                    showNotification(data.message, 'error');
                }
            } catch (error) {
                showNotification('Error submitting form: ' + error.message, 'error');
            }
        });
    </script>
</body>
</html>
<?php
$conn->close();
?>