<?php
session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

// Include the helper function
include 'utils.php';

// Database connection
// Database connection
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "u736339932_sacco";

$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch user details from the database
$user_id = $_SESSION['user_id'];
$sql = "SELECT profile_picture, full_name FROM users WHERE id = ?";
$stmt_profile = $conn->prepare($sql);
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$result = $stmt_profile->get_result();
$user = $result->fetch_assoc();
$stmt_profile->close();
$profile_picture = $user['profile_picture'] ? $user['profile_picture'] : 'https://via.placeholder.com/30';
$_SESSION['full_name'] = $user['full_name'];

// Handle logout
if (isset($_GET['logout']) && $_GET['logout'] == 'true') {
    logActivity($conn, $user_id, 'logout', "User logged out");
    session_destroy();
    header("Location: index.php");
    exit();
}

// Fetch summary data
// 1. Total Groups
$sql = "SELECT COUNT(*) as total_groups FROM groups WHERE created_by = ?";
$stmt_groups = $conn->prepare($sql);
$stmt_groups->bind_param("i", $user_id);
$stmt_groups->execute();
$result = $stmt_groups->get_result();
$total_groups = $result->fetch_assoc()['total_groups'];
$stmt_groups->close();

// 2. Total Members
$sql = "SELECT COUNT(m.id) as total_members 
        FROM members m 
        JOIN groups g ON m.group_id = g.id 
        WHERE g.created_by = ?";
$stmt_members = $conn->prepare($sql);
$stmt_members->bind_param("i", $user_id);
$stmt_members->execute();
$result = $stmt_members->get_result();
$total_members = $result->fetch_assoc()['total_members'];
$stmt_members->close();

// 3. Total Savings
$sql = "SELECT COALESCE(SUM(s.savings_paid), 0) as total_savings 
        FROM savings_paid s 
        JOIN members m ON s.member_id = m.id 
        JOIN groups g ON m.group_id = g.id 
        WHERE g.created_by = ?";
$stmt_savings = $conn->prepare($sql);
$stmt_savings->bind_param("i", $user_id);
$stmt_savings->execute();
$result = $stmt_savings->get_result();
$total_savings = $result->fetch_assoc()['total_savings'];
$stmt_savings->close();

// 4. Total Boosters
$sql = "SELECT COALESCE(SUM(b.booster_paid), 0) as total_boosters 
        FROM boosters b 
        JOIN members m ON b.member_id = m.id 
        JOIN groups g ON m.group_id = g.id 
        WHERE g.created_by = ?";
$stmt_boosters = $conn->prepare($sql);
$stmt_boosters->bind_param("i", $user_id);
$stmt_boosters->execute();
$result = $stmt_boosters->get_result();
$total_boosters = $result->fetch_assoc()['total_boosters'];
$stmt_boosters->close();

// 5. Total Short-Term Loans (Current Balance)
$sql = "SELECT COALESCE(SUM(stl.current_balance), 0) as total_short_term_loans 
        FROM short_term_loan stl 
        JOIN members m ON stl.member_id = m.id 
        JOIN groups g ON m.group_id = g.id 
        WHERE g.created_by = ?";
$stmt_short_term_loans = $conn->prepare($sql);
$stmt_short_term_loans->bind_param("i", $user_id);
$stmt_short_term_loans->execute();
$result = $stmt_short_term_loans->get_result();
$total_short_term_loans = $result->fetch_assoc()['total_short_term_loans'];
$stmt_short_term_loans->close();

// 6. Total Long-Term Loans (Current Balance)
$sql = "SELECT COALESCE(SUM(ltl.current_balance), 0) as total_long_term_loans 
        FROM long_term_loan ltl 
        JOIN members m ON ltl.member_id = m.id 
        JOIN groups g ON m.group_id = g.id 
        WHERE g.created_by = ?";
$stmt_long_term_loans = $conn->prepare($sql);
$stmt_long_term_loans->bind_param("i", $user_id);
$stmt_long_term_loans->execute();
$result = $stmt_long_term_loans->get_result();
$total_long_term_loans = $result->fetch_assoc()['total_long_term_loans'];
$stmt_long_term_loans->close();

// 7. Total Loan Payments (Short-Term + Long-Term)
$sql = "SELECT COALESCE(SUM(payment_amount), 0) as total_loan_payments
        FROM (
            SELECT stlp.payment_amount 
            FROM short_term_loan_payments stlp 
            JOIN members m ON stlp.member_id = m.id 
            JOIN groups g ON m.group_id = g.id 
            WHERE g.created_by = ?
            UNION ALL
            SELECT ltlp.payment_amount 
            FROM long_term_loan_payments ltlp 
            JOIN members m ON ltlp.member_id = m.id 
            JOIN groups g ON m.group_id = g.id 
            WHERE g.created_by = ?
        ) as combined_payments";
$stmt_loan_payments = $conn->prepare($sql);
$stmt_loan_payments->bind_param("ii", $user_id, $user_id);
$stmt_loan_payments->execute();
$result = $stmt_loan_payments->get_result();
$total_loan_payments = $result->fetch_assoc()['total_loan_payments'];
$stmt_loan_payments->close();

// 8. Total Short-Term Payments
$sql = "SELECT COALESCE(SUM(stlp.payment_amount), 0) as total_short_term_payments 
        FROM short_term_loan_payments stlp 
        JOIN members m ON stlp.member_id = m.id 
        JOIN groups g ON m.group_id = g.id 
        WHERE g.created_by = ?";
$stmt_short_term_payments = $conn->prepare($sql);
$stmt_short_term_payments->bind_param("i", $user_id);
$stmt_short_term_payments->execute();
$result = $stmt_short_term_payments->get_result();
$total_short_term_payments = $result->fetch_assoc()['total_short_term_payments'];
$stmt_short_term_payments->close();

// 9. Total Long-Term Payments
$sql = "SELECT COALESCE(SUM(ltlp.payment_amount), 0) as total_long_term_payments 
        FROM long_term_loan_payments ltlp 
        JOIN members m ON ltlp.member_id = m.id 
        JOIN groups g ON m.group_id = g.id 
        WHERE g.created_by = ?";
$stmt_long_term_payments = $conn->prepare($sql);
$stmt_long_term_payments->bind_param("i", $user_id);
$stmt_long_term_payments->execute();
$result = $stmt_long_term_payments->get_result();
$total_long_term_payments = $result->fetch_assoc()['total_long_term_payments'];
$stmt_long_term_payments->close();

// Close the database connection
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard</title>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
  <style>
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }
    body {
      display: flex;
      min-height: 100vh;
      background: #f0f2f5;
    }
    .sidebar {
      width: 250px;
      background: linear-gradient(180deg, #1a2a6c 0%, #4b6cb7 100%);
      color: white;
      padding: 30px 20px;
      position: fixed;
      height: 100%;
      box-shadow: 2px 0 10px rgba(0,0,0,0.1);
      display: flex;
      flex-direction: column;
    }
    .sidebar h2 {
      font-size: 26px;
      margin-bottom: 30px;
      text-align: center;
      flex-shrink: 0;
    }
    .sidebar ul {
      list-style: none;
      flex: 1;
      overflow-y: auto;
      max-height: calc(100vh - 120px);
      scrollbar-width: thin;
      scrollbar-color: rgba(255,255,255,0.5) rgba(255,255,255,0.1);
    }
    .sidebar ul::-webkit-scrollbar {
      width: 8px;
    }
    .sidebar ul::-webkit-scrollbar-track {
      background: rgba(255,255,255,0.1);
      border-radius: 4px;
    }
    .sidebar ul::-webkit-scrollbar-thumb {
      background: rgba(255,255,255,0.5);
      border-radius: 4px;
    }
    .sidebar ul::-webkit-scrollbar-thumb:hover {
      background: rgba(255,255,255,0.7);
    }
    .sidebar ul li {
      margin: 20px 0;
    }
    .sidebar ul li a {
      color: white;
      text-decoration: none;
      display: flex;
      align-items: center;
      padding: 10px;
      border-radius: 5px;
      transition: background 0.3s;
    }
    .sidebar ul li a i {
      margin-right: 15px;
    }
    .sidebar ul li a:hover {
      background: rgba(255,255,255,0.2);
    }
    .main-content {
      margin-left: 250px;
      flex: 1;
      padding: 30px;
      background: #f0f2f5;
    }
    .header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: linear-gradient(90deg, #1a2a6c 0%, #4b6cb7 100%);
      color: white;
      padding: 15px 30px;
      border-radius: 8px;
      box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }
    .header h1 {
      font-size: 24px;
      font-weight: 600;
    }
    .header .user-info {
      display: flex;
      align-items: center;
      gap: 15px;
    }
    .header .user-info img {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      border: 2px solid white;
      transition: transform 0.3s;
    }
    .header .user-info img:hover {
      transform: scale(1.1);
    }
    .header .user-info .status {
      background: #ff4d4d;
      padding: 5px 15px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 500;
    }
    .header .user-info .user-name {
      font-size: 16px;
      font-weight: 500;
    }
    .header .user-info .logout {
      color: #ff4d4d;
      text-decoration: none;
      font-size: 14px;
      padding: 8px 15px;
      border-radius: 20px;
      transition: background 0.3s;
    }
    .header .user-info .logout:hover {
      background: rgba(255, 77, 77, 0.2);
    }
    .header .user-info i {
      font-size: 18px;
      cursor: pointer;
      transition: color 0.3s;
    }
    .header .user-info i:hover {
      color: #b3c7ff;
    }
    .dashboard {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
      gap: 20px;
      max-width: 1200px;
      margin: 30px auto;
    }
    .card {
      background: white;
      padding: 20px;
      border-radius: 10px;
      box-shadow: 0 4px 15px rgba(0,0,0,0.05);
      text-align: center;
      transition: transform 0.3s;
    }
    .card:hover {
      transform: translateY(-5px);
    }
    .card i {
      font-size: 40px;
      color: #1a2a6c;
      margin-bottom: 15px;
    }
    .card h3 {
      font-size: 18px;
      color: #333;
      margin-bottom: 10px;
      font-weight: 600;
    }
    .card p {
      font-size: 24px;
      color: #1a2a6c;
      font-weight: 700;
    }
    @media (max-width: 768px) {
      .sidebar {
        width: 200px;
      }
      .main-content {
        margin-left: 200px;
        padding: 20px;
      }
      .header {
        flex-direction: column;
        gap: 15px;
        text-align: center;
      }
      .header .user-info {
        flex-wrap: wrap;
        justify-content: center;
      }
      .sidebar ul {
        max-height: calc(100vh - 110px);
      }
    }
    @media (max-width: 480px) {
      .sidebar {
        width: 100%;
        height: auto;
        position: static;
      }
      .main-content {
        margin-left: 0;
      }
      .sidebar ul {
        max-height: 300px;
      }
    }
  </style>
</head>
<body>
  <!-- Sidebar -->
  <div class="sidebar">
    <h2>WEMA EMPOWERMENT</h2>
    <ul>
      <li><a href="admin_dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a></li>
      <li><a href="registergroup.php"><i class="fas fa-users"></i> Groups</a></li>
      <li><a href="grouplists.php"><i class="fas fa-list"></i> Group Lists</a></li>
      <li><a href="mass_entry.php"><i class="fas fa-file-import"></i> Mass Entry</a></li>
      <li><a href="booster.php"><i class="fas fa-rocket"></i> Booster</a></li>
      <li><a href="shorttermloans.php"><i class="fas fa-money-bill-wave"></i> Short-Term Loans</a></li>
      <li><a href="longtermloans.php"><i class="fas fa-hand-holding-usd"></i> Long-Term Loans</a></li>
      <li><a href="loan_payments.php"><i class="fas fa-credit-card"></i> Loan Payments</a></li>
      <li><a href="advance_loan.php"><i class="fas fa-arrow-right"></i> Advance → Loan</a></li>
      <li><a href="project.php"><i class="fas fa-project-diagram"></i> Projects</a></li>
      <li><a href="admin_settings.php"><i class="fas fa-cog"></i> Settings</a></li>
    </ul>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <!-- Header -->
    <div class="header">
      <h1>Dashboard</h1>
      <div class="user-info">
        <i class="fas fa-calendar-alt"></i>
        <span></span>
        <i class="fas fa-bell"></i>
        <a href="settings.php"><img src="<?php echo htmlspecialchars($profile_picture); ?>" alt="Profile"></a>
        <span class="user-name"><?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
        <span class="status">online</span>
        <a href="dashboard.php?logout=true" class="logout">Logout</a>
      </div>
    </div>

    <!-- Dashboard Summary -->
    <div class="dashboard">
      <div class="card">
        <i class="fas fa-users"></i>
        <h3>Total Groups</h3>
        <p><?php echo $total_groups; ?></p>
      </div>
      <div class="card">
        <i class="fas fa-user-friends"></i>
        <h3>Total Members</h3>
        <p><?php echo $total_members; ?></p>
      </div>
      <div class="card">
        <i class="fas fa-piggy-bank"></i>
        <h3>Total Savings</h3>
        <p><?php echo number_format($total_savings, 2); ?></p>
      </div>
      <div class="card">
        <i class="fas fa-rocket"></i>
        <h3>Total Boosters</h3>
        <p><?php echo number_format($total_boosters, 2); ?></p>
      </div>
      <div class="card">
        <i class="fas fa-money-bill-wave"></i>
        <h3>Total Short-Term Loans</h3>
        <p><?php echo number_format($total_short_term_loans, 2); ?></p>
      </div>
      <div class="card">
        <i class="fas fa-hand-holding-usd"></i>
        <h3>Total Long-Term Loans</h3>
        <p><?php echo number_format($total_long_term_loans, 2); ?></p>
      </div>
      <div class="card">
        <i class="fas fa-credit-card"></i>
        <h3>Total Loan Payments</h3>
        <p><?php echo number_format($total_loan_payments, 2); ?></p>
      </div>
      <div class="card">
        <i class="fas fa-credit-card"></i>
        <h3>Total Short-Term Payments</h3>
        <p><?php echo number_format($total_short_term_payments, 2); ?></p>
      </div>
      <div class="card">
        <i class="fas fa-credit-card"></i>
        <h3>Total Long-Term Payments</h3>
        <p><?php echo number_format($total_long_term_payments, 2); ?></p>
      </div>
    </div>
  </div>
</body>
</html>