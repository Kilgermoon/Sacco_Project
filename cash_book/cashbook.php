<?php
// Database connection
$host = "localhost"; 
$user = "root"; 
$pass = ""; 
$dbname = "cashbook";

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $details = $_POST['details'];
    $joyce = $_POST['joyce'];
    $service_fee = $_POST['service_fee'];
    $insurance = $_POST['insurance'];
    $reg_pbooh = $_POST['reg_pbooh'];
    $project = $_POST['project'];
    $top_up = $_POST['top_up'];
    $banking = $_POST['banking'];
    $cash = $_POST['cash'];
    $from_baimpesa = $_POST['from_baimpesa'];
    $mpesa = $_POST['mpesa'];
    $bank = $_POST['bank'];

    // Calculate total
    $total = $service_fee + $insurance + $reg_pbooh + $project + $top_up + $banking + $cash + $from_baimpesa + $mpesa + $bank;

    // Insert data
    $stmt = $conn->prepare("INSERT INTO transactions (details, joyce, service_fee, insurance, reg_pbooh, project, top_up, banking, cash, from_baimpesa, mpesa, bank, total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssddddddddddd", $details, $joyce, $service_fee, $insurance, $reg_pbooh, $project, $top_up, $banking, $cash, $from_baimpesa, $mpesa, $bank, $total);

    if ($stmt->execute()) {
        echo "<div class='success'>Form Submitted Successfully</div>";
    } else {
        echo "<div class='error'>Error: " . $stmt->error . "</div>";
    }
    $stmt->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cash Book Entry</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background-color: #f4f4f4;
            margin: 0;
            padding: 20px;
        }
        .container {
            max-width: 500px;
            background: white;
            padding: 20px;
            margin: auto;
            box-shadow: 0 0 10px rgba(0, 0, 0, 0.1);
            border-radius: 10px;
        }
        h2 {
            text-align: center;
            color: #333;
        }
        label {
            display: block;
            font-weight: bold;
            margin-top: 10px;
        }
        input[type="text"], input[type="number"] {
            width: 100%;
            padding: 8px;
            margin-top: 5px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }
        button {
            width: 100%;
            background: #28a745;
            color: white;
            border: none;
            padding: 10px;
            margin-top: 15px;
            font-size: 16px;
            cursor: pointer;
            border-radius: 5px;
        }
        button:hover {
            background: #218838;
        }
        .success {
            background: #d4edda;
            color: #155724;
            padding: 10px;
            margin-bottom: 10px;
            text-align: center;
            border-radius: 5px;
        }
        .error {
            background: #f8d7da;
            color: #721c24;
            padding: 10px;
            margin-bottom: 10px;
            text-align: center;
            border-radius: 5px;
        }
    </style>
    <script>
        function calculateTotal() {
            let fields = ["service_fee", "insurance", "reg_pbooh", "project", "top_up", "banking", "cash", "from_baimpesa", "mpesa", "bank"];
            let total = 0;
            fields.forEach(name => {
                total += parseFloat(document.querySelector(`[name="${name}"]`).value) || 0;
            });
            document.querySelector('[name="total"]').value = total;
        }
    </script>
</head>
<body>
    <div class="container">
        <h2>Cash Book Entry</h2>
        <form method="POST">
            <label>Details (Name):</label>
            <input type="text" name="details" required>

            <label>Joyce:</label>
            <input type="text" name="joyce">

            <label>Service Fee:</label>
            <input type="number" name="service_fee" oninput="calculateTotal()">

            <label>Insurance:</label>
            <input type="number" name="insurance" oninput="calculateTotal()">

            <label>Reg/PBOOH:</label>
            <input type="number" name="reg_pbooh" oninput="calculateTotal()">

            <label>Project:</label>
            <input type="number" name="project" oninput="calculateTotal()">

            <label>Top Up:</label>
            <input type="number" name="top_up" oninput="calculateTotal()">

            <label>Banking:</label>
            <input type="number" name="banking" oninput="calculateTotal()">

            <label>Cash:</label>
            <input type="number" name="cash" oninput="calculateTotal()">

            <label>From Baimpesa:</label>
            <input type="number" name="from_baimpesa" oninput="calculateTotal()">

            <label>Mpesa:</label>
            <input type="number" name="mpesa" oninput="calculateTotal()">

            <label>Bank:</label>
            <input type="number" name="bank" oninput="calculateTotal()">

            <label>Total:</label>
            <input type="number" name="total" readonly>

            <button type="submit">Submit</button>
        </form>
    </div>
</body>
</html>

