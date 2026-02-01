<?php
require_once 'auth_utils.php';

$auth = requireAuth('json');
$conn = $auth['conn'];

$sql = "SELECT column_name, data_type, column_default 
        FROM information_schema.columns 
        WHERE table_name = 'calls' 
        ORDER BY ordinal_position";

$result = pg_query($conn, $sql);
if ($result) {
    echo "Columns in 'calls' table:\n";
    while ($row = pg_fetch_assoc($result)) {
        printf("%-20s | %-20s | %-20s\n", $row['column_name'], $row['data_type'], $row['column_default']);
    }
} else {
    echo "Error: " . pg_last_error($conn);
}
pg_close($conn);
?>
