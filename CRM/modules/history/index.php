<?php
require_once '../../includes/auth_check.php';

// Фильтры
$user_id = $_GET['user_id'] ?? '';
$action = $_GET['action'] ?? '';
$date_from = $_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days'));
$date_to = $_GET['date_to'] ?? date('Y-m-d');
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 100;
$offset = ($page - 1) * $limit;

// Условия для запроса
$where = "WHERE DATE(l.created_at) BETWEEN ? AND ?";
$params = [$date_from, $date_to];

if ($user_id && $user_id !== 'all') {
    $where .= " AND l.user_id = ?";
    $params[] = $user_id;
}

if ($action && $action !== 'all') {
    $where .= " AND l.action = ?";
    $params[] = $action;
}

// Получаем журнал
$stmt = $pdo->prepare("
    SELECT 
        l.*,
        u.full_name as user_name,
        u.login as user_login
    FROM operation_log l
    LEFT JOIN users u ON l.user_id = u.id
    {$where}
    ORDER BY l.created_at DESC
    LIMIT ? OFFSET ?
");

$stmt->execute(array_merge($params, [$limit, $offset]));
$logs = $stmt->fetchAll();

// Общее количество
$countStmt = $pdo->prepare("SELECT COUNT(*) as total FROM operation_log l {$where}");
$countStmt->execute($params);
$total = $countStmt->fetch()['total'];
$totalPages = ceil($total / $limit);

// Получаем список пользователей для фильтра
$usersStmt = $pdo->prepare("SELECT id, full_name, login FROM users ORDER BY full_name");
$usersStmt->execute();
$users = $usersStmt->fetchAll();

// Получаем список уникальных действий
$actionsStmt = $pdo->prepare("SELECT DISTINCT action FROM operation_log ORDER BY action");
$actionsStmt->execute();
$actions = $actionsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Журнал операций - CRM KKM</title>
    <link rel="stylesheet" href="../../css/style.css">
    <style>
        .filters {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
        
        .filter-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
        }
        
        .filter-group label {
            margin-bottom: 5px;
            font-weight: 500;
            color: #495057;
        }
        
        .log-entry {
            background: white;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
            border-left: 4px solid #3498db;
            font-family: 'Consolas', 'Monaco', monospace;
            font-size: 13px;
        }
        
        .log-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 8px;
            padding-bottom: 8px;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .log-timestamp {
            color: #666;
            font-size: 12px;
        }
        
        .log-user {
            font-weight: bold;
            color: #3498db;
        }
        
        .log-action {
            background: #e3f2fd;
            color: #1976d2;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
        }
        
        .log-details {
            color: #333;
            margin: 8px 0;
            word-break: break-all;
        }
        
        .log-ip {
            color: #888;
            font-size: 11px;
            text-align: right;
        }
        
        .action-login { border-left-color: #28a745; }
        .action-logout { border-left-color: #dc3545; }
        .action-check_printed { border-left-color: #17a2b8; }
        .action-shift_opened { border-left-color: #ffc107; }
        .action-shift_closed { border-left-color: #6c757d; }
        .action-goods_received { border-left-color: #20c997; }
        
        .console-output {
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 20px;
            border-radius: 8px;
            font-family: 'Consolas', 'Monaco', monospace;
            font-size: 13px;
            max-height: 600px;
            overflow-y: auto;
            margin-bottom: 20px;
        }
        
        .log-line {
            margin-bottom: 5px;
            padding: 3px 0;
            border-bottom: 1px solid #2d2d2d;
        }
        
        .log-line:hover {
            background: #2d2d2d;
        }
        
        .log-line.error {
            color: #f44747;
        }
        
        .log-line.warning {
            color: #cca700;
        }
        
        .log-line.info {
            color: #3794ff;
        }
        
        .log-line.success {
            color: #4ec9b0;
        }
        
        .export-buttons {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-bottom: 20px;
        }
        
        .pagination-info {
            text-align: center;
            color: #666;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-history"></i> Журнал операций</h1>
            <a href="../../index.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
        <!-- Фильтры -->
        <div class="filters">
            <form method="GET" id="filterForm">
                <div class="filter-row">
                    <div class="filter-group">
                        <label>Пользователь</label>
                        <select name="user_id" class="form-control">
                            <option value="all">Все пользователи</option>
                            <?php foreach ($users as $user): ?>
                            <option value="<?php echo $user['id']; ?>" 
                                <?php echo $user_id == $user['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($user['full_name']); ?> (<?php echo $user['login']; ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label>Действие</label>
                        <select name="action" class="form-control">
                            <option value="all">Все действия</option>
                            <?php foreach ($actions as $actionItem): ?>
                            <option value="<?php echo $actionItem['action']; ?>"
                                <?php echo $action == $actionItem['action'] ? 'selected' : ''; ?>>
                                <?php echo $actionItem['action']; ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label>С даты</label>
                        <input type="date" name="date_from" class="form-control" 
                               value="<?php echo htmlspecialchars($date_from); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label>По дату</label>
                        <input type="date" name="date_to" class="form-control" 
                               value="<?php echo htmlspecialchars($date_to); ?>">
                    </div>
                </div>
                
                <div style="display: flex; gap: 10px; justify-content: flex-end;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> Применить фильтры
                    </button>
                    <a href="?" class="btn btn-secondary">Сбросить</a>
                </div>
            </form>
        </div>
        
        <!-- Экспорт -->
        <div class="export-buttons">
            <button class="btn btn-success" onclick="exportLogs('csv')">
                <i class="fas fa-file-csv"></i> Экспорт в CSV
            </button>
            <button class="btn btn-warning" onclick="exportLogs('txt')">
                <i class="fas fa-file-alt"></i> Экспорт в TXT
            </button>
        </div>
        
        <!-- Консольный вывод -->
        <div class="console-output">
            <?php if (count($logs) > 0): ?>
                <?php foreach ($logs as $log): ?>
                <div class="log-line <?php echo getLogClass($log['action']); ?>">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 3px;">
                        <span>
                            [<?php echo date('d.m.Y H:i:s', strtotime($log['created_at'])); ?>]
                            <span style="color: #3794ff;"><?php echo htmlspecialchars($log['user_name'] ?? 'Система'); ?></span>
                            <span style="color: #4ec9b0;"><?php echo $log['action']; ?></span>
                        </span>
                        <span style="color: #888; font-size: 11px;"><?php echo $log['ip_address']; ?></span>
                    </div>
                    <div style="color: #d4d4d4; font-size: 12px;">
                        <?php echo htmlspecialchars($log['details']); ?>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="log-line info">
                    <i class="fas fa-info-circle"></i> Записи не найдены
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Пагинация -->
        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <div class="pagination-info">
                Показано <?php echo count($logs); ?> из <?php echo $total; ?> записей
            </div>
            
            <div style="display: flex; justify-content: center; gap: 10px;">
                <?php if ($page > 1): ?>
                <a href="?page=<?php echo $page-1; ?>&<?php echo http_build_query($_GET); ?>" 
                   class="btn btn-sm btn-primary">
                    <i class="fas fa-chevron-left"></i> Назад
                </a>
                <?php endif; ?>
                
                <span style="padding: 8px 12px; background: #f8f9fa; border-radius: 4px;">
                    Страница <?php echo $page; ?> из <?php echo $totalPages; ?>
                </span>
                
                <?php if ($page < $totalPages): ?>
                <a href="?page=<?php echo $page+1; ?>&<?php echo http_build_query($_GET); ?>" 
                   class="btn btn-sm btn-primary">
                    Вперед <i class="fas fa-chevron-right"></i>
                </a>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    
    <script>
        // Экспорт логов
        function exportLogs(format) {
            const params = new URLSearchParams(window.location.search);
            params.set('export', format);
            
            window.open('export_logs.php?' + params.toString(), '_blank');
        }
        
        // Автообновление (каждые 30 секунд)
        let autoRefresh = true;
        
        function toggleAutoRefresh() {
            autoRefresh = !autoRefresh;
            document.getElementById('refreshToggle').innerHTML = 
                autoRefresh ? '<i class="fas fa-pause"></i> Пауза' : '<i class="fas fa-play"></i> Продолжить';
        }
        
        if (autoRefresh) {
            setInterval(() => {
                if (autoRefresh && document.visibilityState === 'visible') {
                    location.reload();
                }
            }, 30000);
        }
        
        // Фильтр по дате "сегодня"
        function setToday() {
            const today = new Date().toISOString().split('T')[0];
            document.querySelector('input[name="date_from"]').value = today;
            document.querySelector('input[name="date_to"]').value = today;
            document.getElementById('filterForm').submit();
        }
        
        // Фильтр по дате "последние 7 дней"
        function setLast7Days() {
            const today = new Date();
            const weekAgo = new Date();
            weekAgo.setDate(today.getDate() - 7);
            
            document.querySelector('input[name="date_from"]').value = weekAgo.toISOString().split('T')[0];
            document.querySelector('input[name="date_to"]').value = today.toISOString().split('T')[0];
            document.getElementById('filterForm').submit();
        }
    </script>
</body>
</html>

<?php
// Функция для определения класса лога
function getLogClass($action) {
    $classes = [
        'login' => 'success',
        'logout' => 'error',
        'check_printed' => 'info',
        'shift_opened' => 'warning',
        'shift_closed' => 'warning',
        'goods_received' => 'success',
        'division_created' => 'info',
        'division_deleted' => 'error',
        'nomenclature_created' => 'info',
        'error' => 'error'
    ];
    
    return $classes[$action] ?? 'info';
}
?>