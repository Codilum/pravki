<?php

require_once 'auth_utils.php';

$auth = requireAuth('page');
$currentUser = $auth['user'];
$conn = $auth['conn'];
$isAdmin = isAdmin($currentUser);
$userid = (int)$currentUser['userid'];

$callClass = "";
$today = date("Y-m-d");
ensureAssignmentTables($conn);

// Параметры
$no_of_records_per_page = 10;

if (isset($_GET['id'])) {
    $id = (int)$_GET['id'];
} else {
    $id = '';
}

if (isset($_GET['search'])) {
    $find_query = $_GET['search'];
} else {
    $find_query = ''; 
}

if (isset($_GET['phone'])) {
    $phone_query = $_GET['phone'];
} else {
    $phone_query = '';
}

if (isset($_GET['universal'])) {
    $universal_query = $_GET['universal'];
} else {
    $universal_query = '';
}

$author_id = isset($_GET['author_id']) ? (int)$_GET['author_id'] : 0;
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

if (isset($_GET['page'])) {
    $page = (int)$_GET['page'];
} else {
    $page = 1;
}

if (isset($_GET['mode'])) {
    $mode = $_GET['mode'];
} else {
    $mode = 'dates';
}


if (isset($_GET['site_page'])) {
    $site_page = (int)$_GET['site_page'];
} else {
    $site_page = 1;
}

if (isset($_GET['highlight_id'])) {
    $highlightId = (int)$_GET['highlight_id'];
} else {
    $highlightId = 0;
}

$response = '';
$cur_page = $page;
// Для БД отступ (offset) считается от 0, но страница у нас 1
$page_db = $page - 1; 

$offset = abs($page_db) * $no_of_records_per_page;

// --- СЧИТАЕМ ОБЩЕЕ КОЛИЧЕСТВО СТРАНИЦ ---
// (Оставляем твою логику, но упрощаем подсчет)
$total_pages = 1; 

function findPagesNumber($query)
{
    global $conn;
    $result = pg_query($conn, $query);
    if ($result) {
        $total_rows = pg_fetch_array($result)[0];
        return ceil($total_rows / 10);
    }
    return 1;
}

// --- ЛОГИКА ЗАПРОСОВ ---

if ($id) {
    $userFilter = $isAdmin ? "" : " WHERE userid = $userid";
    $sql = "SELECT
                next_id,
                next_phonenumber,
                next_sitedomen,
                next_commenttext,
                next_nextcalldate
            FROM (
                select id,
                       lead(id) over (order by id) as next_id,
                       lead(phonenumber) over (order by id) as next_phonenumber,
                       lead(sitedomen) over (order by id) as next_sitedomen,
                       lead(commenttext) over (order by id) as next_commenttext,
                       lead(nextcalldate) over (order by id) as next_nextcalldate
                from calls" . $userFilter . "
            ) as t
            WHERE id = '$id'";
            
    if ($result = pg_query($conn, $sql)) {
        $array = pg_fetch_array($result);
        // var_dump($array); // Убрал вар_дамп, чтобы не мусорить на экране
        if ($array && isset($array['next_sitedomen'])) {
            $find_query = $array['next_sitedomen'];
        }
    }
}

if ($site_page < 1) {
    $site_page = 1;
}

$sort_direction = 'ASC';
$site_navigation = '';
$accessCondition = $isAdmin
    ? "1=1"
    : "(calls.userid = '$userid' OR EXISTS (SELECT 1 FROM call_assignments ca WHERE ca.call_id = calls.id AND ca.assigned_to = '$userid'))";

if ($author_id > 0) {
    $accessCondition .= " AND (calls.userid = '$author_id')";
}

if ($status_filter !== '') {
    // The status is saved in the comment as "[Статус: Status]"
    // However, some older records might just have the status at the beginning.
    // To be safe, we'll search for the status name in the comment.
    $escapedStatus = pg_escape_string($conn, $status_filter);
    $accessCondition .= " AND (calls.commenttext LIKE '%" . $escapedStatus . "%')";
}

if ($highlightId > 0) {
    $page = 1;
    $cur_page = 1;
    $page_db = 0;
    $offset = 0;
}

$summaryTotal = 0;
$summaryToday = 0;

// Personal stats for the header (unaffected by filters)
$userTodaySavesQuery = "SELECT COUNT(*) FROM calls WHERE calls.userid = $userid AND calls.updated_at::date = '$today'";
$userTodaySavesResult = pg_query($conn, $userTodaySavesQuery);
$userTodaySaves = $userTodaySavesResult ? (int)pg_fetch_array($userTodaySavesResult)[0] : 0;

// Формируем основной SQL
if ($mode === 'history') {
    $history_filter = "";
    if ($find_query) {
        $history_filter = " AND calls.sitedomen = '$find_query'";
    } elseif ($universal_query) {
        $history_filter = " AND (calls.phonenumber ILIKE '%$universal_query%' OR calls.sitedomen ILIKE '%$universal_query%' OR calls.commenttext ILIKE '%$universal_query%' OR TO_CHAR(calls.nextcalldate, 'DD.MM.YYYY') ILIKE '%$universal_query%')";
    }

    $sql = "SELECT calls.*, users.userlogin FROM calls
            LEFT JOIN users ON calls.userid = users.userid
            WHERE $accessCondition $history_filter
            ORDER BY calls.id DESC
            LIMIT $no_of_records_per_page
            OFFSET $offset";

    $sql_pages = "SELECT COUNT(*) FROM calls WHERE $accessCondition $history_filter";
    $total_pages = findPagesNumber($sql_pages);

    $summaryTotalResult = pg_query($conn, "SELECT COUNT(*) FROM calls WHERE $accessCondition $history_filter");
    $summaryTodayResult = pg_query($conn, "SELECT COUNT(*) FROM calls WHERE $accessCondition $history_filter AND calls.updated_at::date = '$today'");
    $summaryTotal = $summaryTotalResult ? (int)pg_fetch_array($summaryTotalResult)[0] : 0;
    $summaryToday = $summaryTodayResult ? (int)pg_fetch_array($summaryTodayResult)[0] : 0;
    
    $site_navigation = ""; // No site-by-site navigation in history anymore
} else {
    if ($find_query) {
        $sql = "SELECT calls.*, users.userlogin FROM calls
                LEFT JOIN users ON calls.userid = users.userid
                WHERE calls.sitedomen = '$find_query' 
                AND $accessCondition
                ORDER BY " . ($highlightId ? "CASE WHEN calls.id = $highlightId THEN 0 ELSE 1 END, " : "") . "calls.nextcalldate " . $sort_direction . " NULLS LAST, calls.id " . $sort_direction . "
                LIMIT $no_of_records_per_page
                OFFSET $offset";
                
        $sql_pages = "SELECT COUNT(*) FROM calls 
                      WHERE sitedomen = '$find_query' AND $accessCondition";
        $total_pages = findPagesNumber($sql_pages);

    } else if ($phone_query) {
        $sql = "SELECT calls.*, users.userlogin FROM calls
                LEFT JOIN users ON calls.userid = users.userid
                WHERE calls.phonenumber = '$phone_query' 
                AND $accessCondition
                ORDER BY " . ($highlightId ? "CASE WHEN calls.id = $highlightId THEN 0 ELSE 1 END, " : "") . "calls.nextcalldate " . $sort_direction . " NULLS LAST, calls.id " . $sort_direction . "
                LIMIT $no_of_records_per_page
                OFFSET $offset";
                
        $sql_pages = "SELECT COUNT(*) FROM calls 
                      WHERE phonenumber = '$phone_query' AND $accessCondition";
        $total_pages = findPagesNumber($sql_pages);
    } else if ($universal_query) {
        $uni_cond = "(calls.phonenumber ILIKE '%$universal_query%' OR calls.sitedomen ILIKE '%$universal_query%' OR calls.commenttext ILIKE '%$universal_query%' OR TO_CHAR(calls.nextcalldate, 'DD.MM.YYYY') ILIKE '%$universal_query%')";
        $sql = "SELECT calls.*, users.userlogin FROM calls
                LEFT JOIN users ON calls.userid = users.userid
                WHERE $uni_cond 
                AND $accessCondition
                ORDER BY " . ($highlightId ? "CASE WHEN calls.id = $highlightId THEN 0 ELSE 1 END, " : "") . "calls.nextcalldate " . $sort_direction . " NULLS LAST, calls.id " . $sort_direction . "
                LIMIT $no_of_records_per_page
                OFFSET $offset";
                
        $sql_pages = "SELECT COUNT(*) FROM calls 
                      WHERE $uni_cond AND $accessCondition";
        $total_pages = findPagesNumber($sql_pages);
    } else {
        $sql = "SELECT calls.*, users.userlogin FROM calls
                LEFT JOIN users ON calls.userid = users.userid
                WHERE $accessCondition
                ORDER BY " . ($highlightId ? "CASE WHEN calls.id = $highlightId THEN 0 ELSE 1 END, " : "") . "calls.nextcalldate " . $sort_direction . " NULLS LAST, calls.id " . $sort_direction . "
                LIMIT $no_of_records_per_page
                OFFSET $offset";
                
        $sql_pages = "SELECT COUNT(*) FROM calls WHERE $accessCondition";
        $total_pages = findPagesNumber($sql_pages);
    }

    $summaryFilter = $accessCondition;
    if ($find_query) {
        $summaryFilter .= " AND calls.sitedomen = '$find_query'";
    } elseif ($phone_query) {
        $summaryFilter .= " AND calls.phonenumber = '$phone_query'";
    } elseif ($universal_query) {
        $summaryFilter .= " AND (calls.phonenumber ILIKE '%$universal_query%' OR calls.sitedomen ILIKE '%$universal_query%' OR calls.commenttext ILIKE '%$universal_query%' OR TO_CHAR(calls.nextcalldate, 'DD.MM.YYYY') ILIKE '%$universal_query%')";
    }

    $summaryTotalResult = pg_query($conn, "SELECT COUNT(*) FROM calls WHERE $summaryFilter");
    $summaryTodayResult = pg_query($conn, "SELECT COUNT(*) FROM calls WHERE $summaryFilter AND calls.updated_at::date = '$today'");
    $summaryTotal = $summaryTotalResult ? (int)pg_fetch_array($summaryTotalResult)[0] : 0;
    $summaryToday = $summaryTodayResult ? (int)pg_fetch_array($summaryTodayResult)[0] : 0;
}

$_POST['total'] = $total_pages;

// Выполняем запрос
if ($sql && ($result = pg_query($conn, $sql))) {
    
    // !!! УБРАЛ СТРОКУ: $array = pg_fetch_array($result); 
    // Она съедала первую запись. Теперь цикл начнется сразу с первой строки.

    echo $site_navigation;
    echo '<div class="summary-bar-hidden" style="display:none;">
            <span class="summary-today-value">' . $summaryToday . '</span>
            <span class="user-today-value">' . $userTodaySaves . '</span>
          </div>';
    echo '<div id="table">
            <table>
                <thead>
                    <tr>
                        <td class="actions"></td>
                        <td class="phone">Телефон</td>
                        <td class="site">Сайт</td>
                        <td>Комментарий</td>
                    </tr>
                </thead>
                <tbody id="tbody">';

    while ($array = pg_fetch_array($result)) {
        $commentText = $array['commenttext'] ?? '';
        $commentBody = $commentText;
        $commentTimestamp = extractCommentTimestamp($commentText);
        if ($commentTimestamp) {
            $commentBody = trim(preg_replace('/^\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}:\d{2}\s*/', '', $commentText));
        }
        $editable = $commentTimestamp ? isCommentEditable($commentTimestamp) : false;
        if (!$isAdmin && (int)$array['userid'] !== $userid) {
            $editable = false;
        }

        if ($array['nextcalldate'] != NULL) {
            $callDateValue = date("Y-m-d", strtotime($array['nextcalldate']));
            $callDate = date("d.m.Y", strtotime($array['nextcalldate']));
        } else {
            $callDateValue = "";
            $callDate = "";
        }

        $callClass = checkCallDate($callDateValue, $today);
        $tel_link = $array['phonenumber'];

        $rowHighlightClass = $highlightId > 0 && (int)$array['id'] === $highlightId ? ' highlighted-row' : '';
        echo '<tr id="call-row-' . $array['id'] . '" class="data-row' . $rowHighlightClass . '" value="' . $array['id'] . '" data-id="' . $array['id'] . '" data-phone="' . htmlspecialchars($array['phonenumber'], ENT_QUOTES) . '" data-site="' . htmlspecialchars($array['sitedomen'], ENT_QUOTES) . '" data-comment="' . htmlspecialchars($commentBody, ENT_QUOTES) . '" data-editable="' . ($editable ? 1 : 0) . '" data-call-date="' . $callDate . '">';
        echo '<td class="actions"><div class="row-actions" data-call-id="' . $array['id'] . '">
                <button type="button" class="row-actions-toggle" title="Передать или скопировать">🔗</button>
                <div class="row-actions-menu">
                    <div class="row-actions-title">Передать запись</div>
                    <select class="row-actions-select"></select>
                    <div class="row-actions-buttons">
                        <button type="button" class="row-actions-send" title="Отправить">📤</button>
                        <button type="button" class="row-actions-copy" title="Скопировать ссылку">📋</button>
                    </div>
                    <div class="row-actions-status"></div>
                </div>
            </div></td>';
        echo '<td class="phone"><a href="tel:' .str_replace([' ', '(', ')','-'], ["","","",""], $tel_link). '">'.$array['phonenumber'].'</td>';
        echo '<td class="site"><a href="https://' . $array['sitedomen'] . '" target="_blank">' . $array['sitedomen'] . '</a></td>';

        $authorName = $array['userlogin'] ?? '';
        $authorLabel = ($array['userid'] == $userid) ? 'Я' : ($authorName !== '' ? $authorName : 'Неизвестно');
        $authorId = (int)$array['userid'];
        // Добавил htmlspecialchars для безопасности
        $commentDisplay = '';
        if ($callDate !== '') {
            $commentDisplay .= '<div class="comment-nextcall ' . $callClass . '"><span class="comment-nextcall-label">следующий звонок</span><span class="comment-nextcall-date">' . $callDate . '</span></div>';
        }
        if ($commentTimestamp) {
            $commentDisplay .= '<strong>' . htmlspecialchars($commentTimestamp) . '</strong><br>';
        }
        if ($commentBody !== '') {
            $commentDisplay .= nl2br(htmlspecialchars($commentBody));
        }
        echo '<td class="comment"><div class="comment-userid">Автор: ' . htmlspecialchars($authorLabel) . ' (ID ' . $authorId . ')</div><div class="comment-text" style="position: relative;">' . $commentDisplay . '</div></td>';
        echo '</tr>';
    }

    echo '</tbody>
        </table>
    </div>';

    // === ГЕНЕРАЦИЯ ПАГИНАЦИИ (ЦИФРЫ 1 2 3...) ===
    // Это заменит старый блок "Первый/Последний" на нужный дизайн
    
    $response .= "<div class='pagination'><ul>";

    // Кнопка НАЗАД
    if ($cur_page > 1) {
        $prev = $cur_page - 1;
        $response .= "<li><a href='javascript:void(0);' p='" . $prev . "'>&laquo;</a></li>";
    } else {
        $response .= "<li class='disabled'><a>&laquo;</a></li>";
    }

    // Ограничение количества кнопок (чтобы не было 1...500)
    $range = 2; 
    $start_loop = ($cur_page - $range) > 1 ? ($cur_page - $range) : 1;
    $end_loop   = ($cur_page + $range) < $total_pages ? ($cur_page + $range) : $total_pages;

    // Первая страница + точки, если нужно
    if ($start_loop > 1) {
        $response .= "<li><a href='javascript:void(0);' p='1'>1</a></li>";
        if ($start_loop > 2) {
            $response .= "<li class='disabled'><a>...</a></li>";
        }
    }

    // Цикл страниц
    for ($i = $start_loop; $i <= $end_loop; $i++) {
        if ($cur_page == $i) {
            $response .= "<li class='active'><a>" . $i . "</a></li>";
        } else {
            $response .= "<li><a href='javascript:void(0);' p='" . $i . "'>" . $i . "</a></li>";
        }
    }

    // Последняя страница + точки, если нужно
    if ($end_loop < $total_pages) {
        if ($end_loop < $total_pages - 1) {
            $response .= "<li class='disabled'><a>...</a></li>";
        }
        $response .= "<li><a href='javascript:void(0);' p='" . $total_pages . "'>" . $total_pages . "</a></li>";
    }

    // Кнопка ВПЕРЕД
    if ($cur_page < $total_pages) {
        $next = $cur_page + 1;
        $response .= "<li><a href='javascript:void(0);' p='" . $next . "'>&raquo;</a></li>";
    } else {
        $response .= "<li class='disabled'><a>&raquo;</a></li>";
    }

    $response .= "</ul></div>";
    echo($response);

} else {
    if ($mode === 'history') {
        echo $site_navigation;
        echo '<div class="summary-bar-hidden" style="display:none;">
                <span class="summary-today-value">' . $summaryToday . '</span>
                <span class="user-today-value">' . $userTodaySaves . '</span>
              </div>';
        echo '<div class="empty-state">Нет данных для отображения.</div>';
    } else {
        echo "Error: " . $sql . "<br>" . pg_last_error();
    }
}

pg_close($conn);

function checkCallDate($checkDate, $today)
{
    if (!$checkDate) {
        return "";
    }
    $dateTimestamp1 = strtotime($checkDate);
    $dateTimestamp2 = strtotime($today);

    $callType = "";

    if ($dateTimestamp1 < $dateTimestamp2) {
        $callType = "pastCall";
    } else if ($dateTimestamp1 == $dateTimestamp2) {
        $callType = "todayCall";
    } else {
        $callType = "nexCall";
    }

    return $callType;
}

function extractCommentTimestamp($commentText)
{
    if (preg_match('/^(\d{2}\.\d{2}\.\d{4} \d{2}:\d{2}:\d{2})/', $commentText, $matches)) {
        return $matches[1];
    }
    return null;
}

function isCommentEditable($timestamp)
{
    $commentTime = DateTime::createFromFormat('d.m.Y H:i:s', $timestamp);
    if (!$commentTime) {
        return false;
    }
    $now = new DateTime();
    $diffSeconds = $now->getTimestamp() - $commentTime->getTimestamp();
    return $diffSeconds >= 0 && $diffSeconds <= 3600;
}
?>
