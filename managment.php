<?php
require_once 'auth_utils.php';

$auth = requireAuth('page');
$currentUser = $auth['user'];
$conn = $auth['conn'];
$currentUserRoleLabel = isAdmin($currentUser) ? 'Администратор' : 'Пользователь';
$hasOffice = usersHasColumn($conn, 'useroffice');
$hasRole = usersHasColumn($conn, 'userrole');

$todayDate = date("Y-m-d");
$userTodaySavesQuery = "SELECT COUNT(*) FROM calls WHERE calls.userid = " . (int)$currentUser['userid'] . " AND calls.updated_at::date = '$todayDate'";
$userTodaySavesResult = pg_query($conn, $userTodaySavesQuery);
$userTodaySavesInitial = $userTodaySavesResult ? (int)pg_fetch_array($userTodaySavesResult)[0] : 0;

// if (!isAdmin($currentUser)) {
//     http_response_code(403);
//     echo '<div class="container"><div class="forms">Доступ запрещен.</div></div>';
//     exit();
// }

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $login = trim($_POST['login'] ?? '');
    $office = trim($_POST['office'] ?? '');
    $role = trim($_POST['role'] ?? 'user');
    $password = trim($_POST['password'] ?? '');

    if (!$hasRole) {
        $role = 'user';
    } elseif (!in_array($role, ['admin', 'user'], true)) {
        $role = 'user';
    }

    if ($action === 'create') {
        if ($login === '' || $password === '') {
            $error = 'Заполните имя пользователя и пароль.';
        } elseif ($hasOffice && $office === '') {
            $error = 'Заполните офис.';
        } elseif (!isPasswordUnique($conn, md5(md5($password)))) {
            $error = 'Этот пароль уже используется другим пользователем.';
        } else {
            $passwordHash = md5(md5($password));
            $columns = ['userlogin', 'userpassword', 'userhash'];
            $params = [$login, $passwordHash, ''];

            if ($hasOffice) {
                $columns[] = 'useroffice';
                $params[] = $office;
            }

            if ($hasRole) {
                $columns[] = 'userrole';
                $params[] = $role;
            }

            $placeholders = [];
            for ($i = 1; $i <= count($params); $i++) {
                $placeholders[] = '$' . $i;
            }

            $result = pg_query_params(
                $conn,
                'INSERT INTO users (' . implode(', ', $columns) . ') VALUES (' . implode(', ', $placeholders) . ')',
                $params
            );

            if ($result) {
                $message = 'Пользователь добавлен.';
            } else {
                $error = 'Не удалось добавить пользователя.';
            }
        }
    }

    if ($action === 'update') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId <= 0 || $login === '') {
            $error = 'Заполните имя пользователя.';
        } elseif ($hasOffice && $office === '') {
            $error = 'Заполните офис.';
        } else {
            if ($password !== '' && !isPasswordUnique($conn, md5(md5($password)), $userId)) {
                $error = 'Этот пароль уже используется другим пользователем.';
            } elseif ($password !== '') {
                $passwordHash = md5(md5($password));
                $updates = ['userlogin = $1', 'userpassword = $2'];
                $params = [$login, $passwordHash];
                if ($hasOffice) {
                    $updates[] = 'useroffice = $' . (count($params) + 1);
                    $params[] = $office;
                }
                if ($hasRole) {
                    $updates[] = 'userrole = $' . (count($params) + 1);
                    $params[] = $role;
                }
                $params[] = $userId;
                $result = pg_query_params(
                    $conn,
                    'UPDATE users SET ' . implode(', ', $updates) . ' WHERE userid = $' . count($params),
                    $params
                );
            } else {
                $updates = ['userlogin = $1'];
                $params = [$login];
                if ($hasOffice) {
                    $updates[] = 'useroffice = $' . (count($params) + 1);
                    $params[] = $office;
                }
                if ($hasRole) {
                    $updates[] = 'userrole = $' . (count($params) + 1);
                    $params[] = $role;
                }
                $params[] = $userId;
                $result = pg_query_params(
                    $conn,
                    'UPDATE users SET ' . implode(', ', $updates) . ' WHERE userid = $' . count($params),
                    $params
                );
            }

            if ($result) {
                $message = 'Данные пользователя обновлены.';
            } else {
                $error = 'Не удалось обновить пользователя.';
            }
        }
    }

    if ($action === 'delete') {
        $userId = (int)($_POST['user_id'] ?? 0);
        if ($userId <= 0) {
            $error = 'Не выбран пользователь для удаления.';
        } else {
            pg_query($conn, 'BEGIN');
            $deleteAssignments = pg_query_params(
                $conn,
                'DELETE FROM call_assignments WHERE assigned_to = $1 OR assigned_by = $1',
                [$userId]
            );
            $deleteCalls = pg_query_params(
                $conn,
                'DELETE FROM calls WHERE userid = $1',
                [$userId]
            );
            $deleteUser = pg_query_params(
                $conn,
                'DELETE FROM users WHERE userid = $1',
                [$userId]
            );

            if ($deleteAssignments && $deleteCalls && $deleteUser) {
                pg_query($conn, 'COMMIT');
                $message = 'Пользователь и все связанные данные удалены.';
            } else {
                pg_query($conn, 'ROLLBACK');
                $error = 'Не удалось удалить пользователя.';
            }
        }
    }
}

$listFields = ['userid', 'userlogin'];
if ($hasOffice) {
    $listFields[] = 'useroffice';
}
if ($hasRole) {
    $listFields[] = 'userrole';
}
$users = pg_query($conn, 'SELECT ' . implode(', ', $listFields) . ' FROM users ORDER BY userlogin');
?>
<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <meta http-equiv="Cache-control" content="no-cache">
    <title>Управление пользователями</title>

    <link href="style.css" media="all" rel="Stylesheet" type="text/css" />
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('edit-modal');
            const form = document.getElementById('edit-user-form');
            if (!modal || !form) {
                return;
            }

            const loginInput = form.querySelector('[name="login"]');
            const officeInput = form.querySelector('[name="office"]');
            const roleSelect = form.querySelector('[name="role"]');
            const userIdInput = form.querySelector('[name="user_id"]');
            const deleteModal = document.getElementById('delete-modal');
            const deleteUserIdInput = deleteModal ? deleteModal.querySelector('[name="user_id"]') : null;

            const closeModal = () => {
                modal.classList.remove('active');
            };

            document.querySelectorAll('.edit-user-button').forEach((button) => {
                button.addEventListener('click', () => {
                    const userId = button.dataset.userId || '';
                    const userLogin = button.dataset.userLogin || '';
                    const userOffice = button.dataset.userOffice || '';
                    const userRole = button.dataset.userRole || 'user';

                    if (userIdInput) {
                        userIdInput.value = userId;
                    }
                    if (loginInput) {
                        loginInput.value = userLogin;
                    }
                    if (officeInput) {
                        officeInput.value = userOffice;
                    }
                    if (roleSelect) {
                        roleSelect.value = userRole;
                    }

                    modal.classList.add('active');
                });
            });

            modal.addEventListener('click', (event) => {
                if (event.target === modal) {
                    closeModal();
                }
            });

            modal.querySelectorAll('[data-modal-close]').forEach((button) => {
                button.addEventListener('click', closeModal);
            });

            const closeDeleteModal = () => {
                if (deleteModal) {
                    deleteModal.classList.remove('active');
                }
            };

            document.querySelectorAll('.delete-user-button').forEach((button) => {
                button.addEventListener('click', () => {
                    const userId = button.dataset.userId || '';
                    if (deleteUserIdInput) {
                        deleteUserIdInput.value = userId;
                    }
                    if (deleteModal) {
                        deleteModal.classList.add('active');
                    }
                });
            });

            if (deleteModal) {
                deleteModal.addEventListener('click', (event) => {
                    if (event.target === deleteModal) {
                        closeDeleteModal();
                    }
                });

                deleteModal.querySelectorAll('[data-modal-close]').forEach((button) => {
                    button.addEventListener('click', closeDeleteModal);
                });
            }
        });
    </script>
</head>
<body>
    <div class="container admin-page">
        <div class="header-container">
            <div class="header-top-tier" style="display: flex; gap: 20px; justify-content: flex-end;">
                <div class="current-user">
                    <span class="current-user-role"><?php echo htmlspecialchars($currentUser['userlogin']); ?> - <?php echo htmlspecialchars($currentUserRoleLabel); ?></span>
                    <span class="header-stat current-user-role" style="margin-left: 10px; font-weight: 600;">Сегодня: <span id="header-today-count"><?php echo $userTodaySavesInitial; ?></span></span>
                </div>
                <div class="top-actions-right">
                    <form class="exit" method="POST" action="logout.php">
                        <input name="submit" type="submit" value="Выйти">
                    </form>
                </div>
            </div>

            <div class="header-bottom-tier" style="position: sticky; top: 0; z-index: 19; background: var(--bg); display: flex; flex-direction: column; gap: 12px; border-radius: 12px;">
                <div class="nav-row" style="display: flex; gap: 10px; align-items: center;">
                    <a href="/main.php" class="home-button">На главную</a>
                    <a href="/transfer_records.php" class="home-button">Передача записей</a>
                </div>
            </div>
        </div>

        <div class="forms">
            <h1>Управление пользователями</h1>

            <?php if ($message !== '') { ?>
                <div class="dialog-message" style="color: var(--success);"><?php echo htmlspecialchars($message); ?></div>
            <?php } ?>
            <?php if ($error !== '') { ?>
                <div class="dialog-message" style="color: var(--danger);"><?php echo htmlspecialchars($error); ?></div>
            <?php } ?>

            <div class="admin-panel">
                <h2>Создать аккаунт</h2>
                <form method="post" class="management-form">
                    <input type="hidden" name="action" value="create">
                    <input name="login" type="text" placeholder="Имя пользователя" required>
                    <input name="password" type="password" placeholder="Пароль" required>
                    <?php if ($hasOffice) { ?>
                        <input name="office" type="text" placeholder="Офис" required>
                    <?php } ?>
                    <select name="role" <?php echo $hasRole ? '' : 'disabled'; ?>>
                        <option value="user">Пользователь</option>
                        <option value="admin">Администратор</option>
                    </select>
                    <input type="submit" value="Добавить">
                </form>
            </div>
        </div>

        <div id="data">
            <table>
                <thead>
                    <tr>
                        <td>Имя пользователя</td>
                        <?php if ($hasOffice) { ?>
                            <td>Офис</td>
                        <?php } ?>
                        <?php if ($hasRole) { ?>
                            <td>Роль</td>
                        <?php } ?>
                        <td>Действие</td>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($users) { ?>
                        <?php while ($user = pg_fetch_assoc($users)) { ?>
                            <tr>
                                <td><?php echo htmlspecialchars($user['userlogin']); ?></td>
                                <?php if ($hasOffice) { ?>
                                    <td><?php echo htmlspecialchars($user['useroffice'] ?? ''); ?></td>
                                <?php } ?>
                                <?php if ($hasRole) { ?>
                                    <td><?php echo ($user['userrole'] ?? 'user') === 'admin' ? 'Администратор' : 'Обычный пользователь'; ?></td>
                                <?php } ?>
                                <td class="admin-table-actions">
                                    <button
                                        type="button"
                                        class="edit-user-button"
                                        data-user-id="<?php echo (int)$user['userid']; ?>"
                                        data-user-login="<?php echo htmlspecialchars($user['userlogin']); ?>"
                                        data-user-office="<?php echo htmlspecialchars($user['useroffice'] ?? ''); ?>"
                                        data-user-role="<?php echo htmlspecialchars($user['userrole'] ?? 'user'); ?>"
                                    >
                                        Редактировать
                                    </button>
                                    <button
                                        type="button"
                                        class="delete-user-button"
                                        data-user-id="<?php echo (int)$user['userid']; ?>"
                                    >
                                        Удалить
                                    </button>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } ?>
                </tbody>
            </table>
        </div>

        <div id="edit-modal" class="modal-overlay" aria-hidden="true">
            <div class="modal-content" role="dialog" aria-modal="true" aria-labelledby="edit-modal-title">
                <div class="modal-header">
                    <div class="modal-title" id="edit-modal-title">Редактирование пользователя</div>
                    <button type="button" class="modal-close" data-modal-close aria-label="Закрыть">×</button>
                </div>
                <form method="post" class="management-form" id="edit-user-form">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="user_id" value="">
                    <input name="login" type="text" placeholder="Имя пользователя" required>
                    <input name="password" type="password" placeholder="Новый пароль (необязательно)">
                    <?php if ($hasOffice) { ?>
                        <input name="office" type="text" placeholder="Офис" required>
                    <?php } ?>
                    <select name="role" <?php echo $hasRole ? '' : 'disabled'; ?>>
                        <option value="user">Пользователь</option>
                        <option value="admin">Администратор</option>
                    </select>
                    <input type="submit" value="Сохранить">
                </form>
            </div>
        </div>

        <div id="delete-modal" class="modal-overlay" aria-hidden="true">
            <div class="modal-content" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title">
                <div class="modal-header">
                    <div class="modal-title" id="delete-modal-title">Удаление пользователя</div>
                    <button type="button" class="modal-close" data-modal-close aria-label="Закрыть">×</button>
                </div>
                <div class="dialog-message">
                    Вы уверены, что хотите удалить аккаунт? Все данные об этом аккаунте будут удалены без возможности восстановления.
                </div>
                <form method="post" class="management-form">
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="user_id" value="">
                    <div class="modal-actions">
                        <button type="button" class="modal-secondary" data-modal-close>Отмена</button>
                        <button type="submit" class="modal-danger">Удалить аккаунт</button>
                    </div>
                </form>
            </div>
        </div>

    </div>
</body>
</html>
