<?php
require_once 'auth_utils.php';

$auth = requireAuth('page');
$currentUser = $auth['user'];
$conn = $auth['conn'];
$isAdmin = isAdmin($currentUser);
$hasOffice = usersHasColumn($conn, 'useroffice');

$filter_date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
$weekAgoDay = date('Y-m-d', strtotime('-7 days'));

$officeColumn = $hasOffice ? 'users.useroffice' : "''";
$groupByOffice = $hasOffice ? 'users.useroffice' : "''";

$sql = "SELECT
            users.userid,
            users.userlogin,
            {$officeColumn} AS office,
            (SELECT COUNT(*) FROM calls
             WHERE calls.updated_at::date = $1 AND users.userid = calls.userid) AS daytotal,
            (SELECT COUNT(*) FROM calls
             WHERE calls.updated_at::date >= $2 AND users.userid = calls.userid) AS weektotal,
            (SELECT COUNT(*) FROM calls
             WHERE users.userid = calls.userid) AS alltotal
        FROM
            users
        LEFT JOIN calls ON users.userid = calls.userid
        GROUP BY users.userid, users.userlogin, {$groupByOffice}
        ORDER BY users.userlogin";

$result = pg_query_params($conn, $sql, [$filter_date, $weekAgoDay]);
?>
<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <meta http-equiv="Cache-control" content="no-cache">
    <title>Статистика по пользователям</title>

    <link href="style.css" media="all" rel="Stylesheet" type="text/css" />
    <link href="jquery-ui.css" media="all" rel="Stylesheet" type="text/css">

    <script src="jquery.min.js" type="text/javascript"></script>
    <script src="jquery.maskedinput.js" type="text/javascript"></script>
    <script src="jquery-ui.js" type="text/javascript"></script>
</head>
<body>
    <div class="container">
        <?php
        // Find current user's daytotal for the header
        $headerTodayCount = 0;
        if ($result) {
            pg_result_seek($result, 0);
            while ($row = pg_fetch_assoc($result)) {
                if ((int)$row['userid'] === (int)$currentUser['userid']) {
                    $headerTodayCount = (int)$row['daytotal'];
                    break;
                }
            }
            pg_result_seek($result, 0); // Reset for the main table loop
        }
        ?>
        <div class="header-container">
            <div class="header-top-tier" style="display: flex; gap: 20px; justify-content: flex-end;">
                
                <div class="top-actions-right">
                    <form class="exit" method="POST" action="logout.php">
                        <input name="submit" type="submit" value="Выйти">
                    </form>
                </div>
            </div>

            <div class="header-bottom-tier" style="position: sticky; top: 0; z-index: 19; background: var(--bg); display: flex; flex-direction: column; gap: 12px; border-radius: 12px;">
                <div class="nav-row" style="display: flex; gap: 10px; align-items: center; justify-content: space-between;">
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <a href="/main.php" class="home-button">На главную</a>
                        <a href="/managment.php" class="home-button">Управление пользователями</a>
                        <a href="/transfer_records.php" class="home-button">Передача записей</a>
                    </div>
                    <div style="display: flex; gap: 5px; align-items: center;">
                        <input type="text" id="filter-date" value="<?php echo htmlspecialchars($filter_date); ?>" style="padding: 8px 12px; border: 1px solid var(--line); border-radius: 8px; width: 120px;">
                        <button type="button" id="apply-filter" class="home-button">Показать</button>
                    </div>
                </div>
            </div>
        </div>
        <script>
            $(function() {
                $("#filter-date").datepicker({
                    dateFormat: "yy-mm-dd"
                });
                $("#apply-filter").click(function() {
                    let date = $("#filter-date").val();
                    window.location.href = "users_stat.php?date=" + date;
                });
            });
        </script>
        <h1>Статистика по пользователям</h1>
        <?php
        if ($result) {
            echo '<div class="usersStat">
                    <table>
                        <thead>
                            <tr>
                                <td>Сотрудник</td>
                                <td>Офис</td>
                                <td>В дату <?php echo htmlspecialchars($filter_date); ?></td>
                                <td>За неделю</td>
                                <td>Всего</td>
                            </tr>
                        </thead>
                        <tbody id="tbody">';

            while ($array = pg_fetch_array($result)) {
                echo '<tr>';
                echo '<td>' . htmlspecialchars($array['userlogin']) . '</td>';
                echo '<td>' . htmlspecialchars($array['office']) . '</td>';
                echo '<td>' . htmlspecialchars($array['daytotal']) . '</td>';
                echo '<td>' . htmlspecialchars($array['weektotal']) . '</td>';
                echo '<td>' . htmlspecialchars($array['alltotal']) . '</td>';
                echo '</tr>';
            }

            echo '</tbody>
                </table>
            </div>';
        } else {
            echo 'Ошибка: ' . htmlspecialchars(pg_last_error($conn));
        }

        pg_close($conn);
        ?>

        <!-- <?php if ($isAdmin) : ?>
            <div class="newUser">
                <form method="post" id="sendForm" action="">
                    <div class="row first-row">
                        <div class="input-column">
                            <div class="find-row">
                                <input name="login" placeholder="Логин" type="text" id="login">
                            </div>
                        </div>
                        <div class="input-column">
                            <div class="find-row">
                                <input name="office" placeholder="Офис" type="text" id="office">
                            </div>
                        </div>
                        <div class="input-column">
                            <div class="find-row">
                                <input name="password" placeholder="Пароль" type="password" id="password">
                            </div>
                        </div>
                        <div class="input-column save-button">
                            <input type="submit" value="Создать" id="btn">
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?> -->
    </div>
</body>
</html>