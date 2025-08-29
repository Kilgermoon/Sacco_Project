<?php
// Database connection for fetching initial data
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "new_cash";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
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
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f8fafc;
            margin: 0;
            padding: 20px;
        }
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin: 20px 0;
            background-color: #fff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }
        th, td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid #e5e7eb;
        }
        th {
            background-color: #1e3a8a;
            color: #fff;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 0.05em;
        }
        td {
            background-color: #fff;
            font-size: 0.95rem;
        }
        tfoot td {
            background-color: #f1f5f9;
            font-weight: 600;
            color: #1e3a8a;
        }
        input, select {
            width: 100%;
            padding: 8px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 0.95rem;
            background-color: #f9fafb;
            transition: border-color 0.2s;
        }
        input:focus, select:focus {
            outline: none;
            border-color: #3b82f6;
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.1);
        }
        input[readonly] {
            background-color: #e5e7eb;
            cursor: not-allowed;
        }
        .search-container {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 20px;
            align-items: center;
        }
        .search-container select, .search-container input {
            max-width: 200px;
        }
        .month-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 15px;
        }
        .month-button {
            padding: 8px 12px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 500;
            background-color: #e5e7eb;
            color: #374151;
            transition: background-color 0.2s, color 0.2s;
        }
        .month-button:hover {
            background-color: #d1d5db;
        }
        .month-button.active {
            background-color: #3b82f6;
            color: #fff;
        }
        button {
            padding: 8px 16px;
            margin: 2px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 500;
            transition: background-color 0.2s, transform 0.1s;
        }
        button:hover {
            transform: translateY(-1px);
        }
        .submit-btn {
            background-color: #3b82f6;
            color: #fff;
        }
        .submit-btn:hover {
            background-color: #2563eb;
        }
        .edit-btn {
            background-color: #10b981;
            color: #fff;
        }
        .edit-btn:hover {
            background-color: #059669;
        }
        .delete-btn {
            background-color: #ef4444;
            color: #fff;
        }
        .delete-btn:hover {
            background-color: #dc2626;
        }
        .row-number {
            text-align: center;
            font-weight: 500;
            color: #374151;
        }
        tr:last-child td {
            border-bottom: none;
        }
        .error {
            color: #ef4444;
            font-size: 0.85rem;
            margin-top: 10px;
        }
        @media (max-width: 768px) {
            th, td, tfoot td {
                padding: 10px 12px;
                font-size: 0.85rem;
            }
            button, .month-button {
                padding: 6px 12px;
                font-size: 0.85rem;
            }
            .search-container {
                flex-direction: column;
                gap: 10px;
            }
            .search-container select, .search-container input {
                max-width: 100%;
            }
            .month-buttons {
                gap: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="month-buttons">
        <button class="month-button" data-month="1">January</button>
        <button class="month-button" data-month="2">February</button>
        <button class="month-button" data-month="3">March</button>
        <button class="month-button" data-month="4">April</button>
        <button class="month-button" data-month="5">May</button>
        <button class="month-button" data-month="6">June</button>
        <button class="month-button" data-month="7">July</button>
        <button class="month-button" data-month="8">August</button>
        <button class="month-button" data-month="9">September</button>
        <button class="month-button" data-month="10">October</button>
        <button class="month-button" data-month="11">November</button>
        <button class="month-button" data-month="12">December</button>
    </div>
    <div class="search-container">
        <select id="monthSearch">
            <option value="">All Months</option>
            <option value="1">January</option>
            <option value="2">February</option>
            <option value="3">March</option>
            <option value="4">April</option>
            <option value="5">May</option>
            <option value="6">June</option>
            <option value="7">July</option>
            <option value="8">August</option>
            <option value="9">September</option>
            <option value="10">October</option>
            <option value="11">November</option>
            <option value="12">December</option>
        </select>
        <input type="text" id="nameGroupSearch" placeholder="Search by Name or Group">
    </div>
    <table id="paymentsTable">
        <thead>
            <tr>
                <th>Row Number</th>
                <th>Date</th>
                <th>S/No</th>
                <th>Details/Individual-Name</th>
                <th>Group</th>
                <th>Mpesa</th>
                <th>Paybill</th>
                <th>Total</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody id="tableBody">
            <?php
            $sql = "SELECT * FROM impromptu_payments ORDER BY created_at DESC";
            $result = $conn->query($sql);
            $rowCount = 0;

            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    $rowCount++;
                    echo "
                    <tr data-id='{$row['id']}' data-db-id='{$row['id']}'>
                        <td class='row-number'>$rowCount</td>
                        <td><input type='date' value='{$row['date']}' disabled></td>
                        <td><input type='text' value='{$row['serial_no']}' disabled></td>
                        <td><input type='text' value='{$row['details']}' disabled class='details-input'></td>
                        <td><input type='text' value='{$row['group_name']}' disabled class='group-input'></td>
                        <td><input type='number' step='0.01' value='{$row['mpesa']}' disabled class='mpesa-input'></td>
                        <td><input type='number' step='0.01' value='{$row['paybill']}' disabled class='paybill-input'></td>
                        <td><input type='number' step='0.01' value='{$row['total']}' readonly disabled class='total-input'></td>
                        <td>
                            <button class='edit-btn' onclick='editRow(this)'>Edit</button>
                            <button class='delete-btn' onclick='confirmDelete(this)'>Delete</button>
                        </td>
                    </tr>";
                }
            }
            ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">Total</td>
                <td id="footerMpesaTotal">0.00</td>
                <td id="footerPaybillTotal">0.00</td>
                <td id="footerGrandTotal">0.00</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
    <div id="errorMessage" class="error"></div>

    <script>
        let rowCount = <?php echo $rowCount; ?>;

        function addRow(data = {}) {
            rowCount++;
            const tbody = document.getElementById('tableBody');
            const row = document.createElement('tr');
            row.dataset.id = data.id || Date.now();

            row.innerHTML = `
                <td class="row-number">${rowCount}</td>
                <td><input type="date" value="${data.date || ''}"></td>
                <td><input type="text" value="${data.serialNo || ''}"></td>
                <td><input type="text" value="${data.details || ''}" class="details-input"></td>
                <td><input type="text" value="${data.group || ''}" class="group-input"></td>
                <td><input type="number" step="0.01" value="${data.mpesa || ''}" class="mpesa-input"></td>
                <td><input type="number" step="0.01" value="${data.paybill || ''}" class="paybill-input"></td>
                <td><input type="number" step="0.01" value="${data.total || ''}" readonly class="total-input"></td>
                <td>
                    <button class="submit-btn" onclick="submitRow(this)">Submit</button>
                </td>
            `;
            tbody.insertBefore(row, tbody.firstChild); // Insert new row at the top

            // Add event listeners for Mpesa and Paybill inputs
            const mpesaInput = row.querySelector('.mpesa-input');
            const paybillInput = row.querySelector('.paybill-input');
            const totalInput = row.querySelector('.total-input');

            function updateTotal() {
                const mpesa = parseFloat(mpesaInput.value) || 0;
                const paybill = parseFloat(paybillInput.value) || 0;
                totalInput.value = (mpesa + paybill).toFixed(2);
                updateFooterTotals();
            }

            mpesaInput.addEventListener('input', updateTotal);
            paybillInput.addEventListener('input', updateTotal);
            updateTotal(); // Initial calculation

            updateRowNumbers();
            filterRows(); // Apply current search filters to new row
        }

        function updateFooterTotals() {
            const mpesaInputs = document.querySelectorAll('.mpesa-input');
            const paybillInputs = document.querySelectorAll('.paybill-input');
            let mpesaSum = 0;
            let paybillSum = 0;

            mpesaInputs.forEach((input, index) => {
                const row = input.closest('tr');
                if (row.style.display !== 'none') {
                    mpesaSum += parseFloat(input.value) || 0;
                    paybillSum += parseFloat(paybillInputs[index].value) || 0;
                }
            });

            document.getElementById('footerMpesaTotal').textContent = mpesaSum.toFixed(2);
            document.getElementById('footerPaybillTotal').textContent = paybillSum.toFixed(2);
            document.getElementById('footerGrandTotal').textContent = (mpesaSum + paybillSum).toFixed(2);
        }

        function filterRows() {
            const monthSearch = document.getElementById('monthSearch').value;
            const nameGroupSearch = document.getElementById('nameGroupSearch').value.toLowerCase();
            const rows = document.querySelectorAll('#tableBody tr');

            rows.forEach(row => {
                const dateInput = row.querySelector('input[type="date"]').value;
                const detailsInput = row.querySelector('.details-input').value.toLowerCase();
                const groupInput = row.querySelector('.group-input').value.toLowerCase();

                // Extract month from date (1-12)
                const rowMonth = dateInput ? new Date(dateInput).getMonth() + 1 : '';
                const matchesMonth = !monthSearch || rowMonth == monthSearch;
                const matchesNameGroup = !nameGroupSearch || 
                    detailsInput.includes(nameGroupSearch) || 
                    groupInput.includes(nameGroupSearch);

                row.style.display = matchesMonth && matchesNameGroup ? '' : 'none';
            });

            updateRowNumbers();
            updateFooterTotals();
        }

        function validateInputs(inputs) {
            const errorMessage = document.getElementById('errorMessage');
            if (!inputs[0].value) {
                errorMessage.textContent = "Date is required.";
                return false;
            }
            if (!inputs[1].value) {
                errorMessage.textContent = "Serial Number is required.";
                return false;
            }
            if (!inputs[2].value) {
                errorMessage.textContent = "Details/Individual-Name is required.";
                return false;
            }
            errorMessage.textContent = "";
            return true;
        }

        function submitRow(button) {
            const row = button.closest('tr');
            const inputs = row.querySelectorAll('input');
            if (!validateInputs(inputs)) return;

            const data = {
                id: row.dataset.id,
                date: inputs[0].value,
                serialNo: inputs[1].value,
                details: inputs[2].value,
                group: inputs[3].value,
                mpesa: parseFloat(inputs[4].value) || 0,
                paybill: parseFloat(inputs[5].value) || 0,
                total: parseFloat(inputs[6].value) || 0
            };

            const isEditing = row.dataset.dbId ? 'update' : 'submit';

            fetch('api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ action: isEditing, data: data, dbId: row.dataset.dbId })
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    inputs.forEach(input => input.disabled = true);
                    row.dataset.dbId = result.dbId || row.dataset.dbId || data.id;
                    button.outerHTML = `
                        <button class="edit-btn" onclick="editRow(this)">Edit</button>
                        <button class="delete-btn" onclick="confirmDelete(this)">Delete</button>
                    `;
                    if (isEditing === 'submit') addRow(); // Add new empty row at the top
                    filterRows(); // Re-apply filters
                } else {
                    document.getElementById('errorMessage').textContent = result.error || "An error occurred.";
                }
            })
            .catch(() => {
                document.getElementById('errorMessage').textContent = "Network error occurred.";
            });
        }

        function editRow(button) {
            const row = button.closest('tr');
            const inputs = row.querySelectorAll('input');
            inputs.forEach((input, index) => {
                if (index !== 6) input.disabled = false; // Keep Total read-only
            });
            row.querySelector('.edit-btn').outerHTML = '<button class="submit-btn" onclick="submitRow(this)">Submit</button>';
            row.querySelector('.delete-btn').remove();

            // Re-attach event listeners for Mpesa and Paybill
            const mpesaInput = row.querySelector('.mpesa-input');
            const paybillInput = row.querySelector('.paybill-input');
            const totalInput = row.querySelector('.total-input');

            function updateTotal() {
                const mpesa = parseFloat(mpesaInput.value) || 0;
                const paybill = parseFloat(paybillInput.value) || 0;
                totalInput.value = (mpesa + paybill).toFixed(2);
                updateFooterTotals();
            }

            mpesaInput.addEventListener('input', updateTotal);
            paybillInput.addEventListener('input', updateTotal);
            updateTotal();

            filterRows(); // Re-apply filters
        }

        function confirmDelete(button) {
            if (window.confirm("Are you sure you want to delete this record?")) {
                deleteRow(button);
            }
        }

        function deleteRow(button) {
            const row = button.closest('tr');
            const id = row.dataset.dbId;

            if (!id) {
                row.remove();
                updateRowNumbers();
                updateFooterTotals();
                return;
            }

            fetch('api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ action: 'delete', id: id })
            })
            .then(response => response.json())
            .then(result => {
                if (result.success) {
                    row.remove();
                    filterRows(); // Re-apply filters
                } else {
                    document.getElementById('errorMessage').textContent = result.error || "An error occurred.";
                }
            })
            .catch(() => {
                document.getElementById('errorMessage').textContent = "Network error occurred.";
            });
        }

        function updateRowNumbers() {
            const rows = document.querySelectorAll('#tableBody tr');
            let visibleCount = 0;
            rows.forEach(row => {
                if (row.style.display !== 'none') {
                    visibleCount++;
                    row.querySelector('.row-number').textContent = visibleCount;
                }
            });
            rowCount = rows.length;
        }

        // Initialize search functionality
        document.getElementById('monthSearch').addEventListener('change', () => {
            const month = document.getElementById('monthSearch').value;
            updateMonthButtons(month);
            filterRows();
        });
        document.getElementById('nameGroupSearch').addEventListener('input', filterRows);

        // Month button functionality
        function updateMonthButtons(selectedMonth) {
            const buttons = document.querySelectorAll('.month-button');
            buttons.forEach(button => {
                const month = button.getAttribute('data-month');
                button.classList.toggle('active', month === selectedMonth);
            });
        }

        document.querySelectorAll('.month-button').forEach(button => {
            button.addEventListener('click', () => {
                const month = button.getAttribute('data-month');
                document.getElementById('monthSearch').value = month;
                updateMonthButtons(month);
                filterRows();
            });
        });

        // Initialize footer totals
        updateFooterTotals();

        // Add initial row with provided data
        <?php if ($rowCount == 0) { ?>
            addRow({
                date: '2025-06-15',
                serialNo: '230',
                details: 'Ganio',
                group: 'solio',
                mpesa: '300',
                paybill: '0',
                total: '300'
            });
        <?php } else { ?>
            addRow();
        <?php } ?>
    </script>
</body>
</html>
<?php $conn->close(); ?>