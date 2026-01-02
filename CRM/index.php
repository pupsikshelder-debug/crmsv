<?php
require_once 'includes/auth_check.php';

// Получаем выбранное подразделение
$division_id = $_SESSION['current_division_id'] ?? null;
$division_name = 'Не выбрано';

if ($division_id) {
    $stmt = $pdo->prepare("SELECT name FROM divisions WHERE id = ?");
    $stmt->execute([$division_id]);
    $division = $stmt->fetch();
    $division_name = $division['name'] ?? 'Не выбрано';
}

// Статистика за сегодня
$today = date('Y-m-d');
$stmt = $pdo->prepare("
    SELECT 
        COUNT(*) as check_count,
        SUM(total_amount) as total_revenue
    FROM checks 
    WHERE DATE(created_at) = ? 
    AND division_id = ?
    AND type = 'sale'
");
$stmt->execute([$today, $division_id]);
$stats = $stmt->fetch();

// Текущая смена
$stmt = $pdo->prepare("
    SELECT * FROM shifts 
    WHERE division_id = ? 
    AND status = 'open'
    ORDER BY opened_at DESC 
    LIMIT 1
");
$stmt->execute([$division_id]);
$current_shift = $stmt->fetch();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <script src="js/kkm_connection.js"></script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CRM KKM - Главная</title>
    <script>var KkmServerAddIn = {};</script>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .header {
            background: #2c3e50;
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .connection-status {
            padding: 10px;
            border-radius: 5px;
            font-weight: bold;
        }
        .connected { background: #27ae60; color: white; }
        .disconnected { background: #e74c3c; color: white; }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 30px 0;
        }
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }
        .stat-card h3 {
            margin: 0 0 10px 0;
            color: #7f8c8d;
        }
        .stat-card .value {
            font-size: 32px;
            font-weight: bold;
            color: #2c3e50;
        }
        .button-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin: 30px 0;
        }
        .btn {
            padding: 15px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            text-align: center;
            text-decoration: none;
            display: block;
        }
        .btn-primary {
            background: #3498db;
            color: white;
        }
        .btn-primary:hover {
            background: #2980b9;
        }
        .btn-secondary {
            background: #2ecc71;
            color: white;
        }
        .btn-secondary:hover {
            background: #27ae60;
        }
        .btn-admin {
            background: #e74c3c;
            color: white;
        }
        .btn-admin:hover {
            background: #c0392b;
        }
        .shift-info {
            background: #ecf0f1;
            padding: 20px;
            border-radius: 10px;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>Связь 22 - CRM</h1>
        <div>
            <span><?php echo htmlspecialchars($_SESSION['user_name']); ?></span> |
            <span><?php echo htmlspecialchars($division_name); ?></span> |
            <a href="logout.php" style="color: white;">Выход</a>
        </div>
    </div>
    
    <div class="container">
        <div id="connectionStatus" class="connection-status" 
     style="padding: 10px; border-radius: 5px; margin: 10px 0; text-align: center;">
    <i class="fas fa-sync fa-spin"></i> Проверка связи...
</div>
        
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Чеков сегодня</h3>
                <div class="value"><?php echo $stats['check_count'] ?? 0; ?></div>
            </div>
            <div class="stat-card">
                <h3>Выручка сегодня</h3>
                <div class="value"><?php echo number_format($stats['total_revenue'] ?? 0, 2); ?> ₽</div>
            </div>
            <?php if ($current_shift): ?>
            <div class="stat-card">
                <h3>Смена #<?php echo $current_shift['kkm_shift_number']; ?></h3>
                <div class="value">Открыта</div>
            </div>
            <?php endif; ?>
        </div>
        
        <?php if ($current_shift): ?>
        <div class="shift-info">
            <h3>Текущая смена</h3>
            <p>Наличные: <?php echo number_format($current_shift['total_cash'], 2); ?> ₽</p>
            <p>Карта: <?php echo number_format($current_shift['total_card'], 2); ?> ₽</p>
            <p>Чеков: <?php echo $current_shift['total_checks']; ?></p>
        </div>
        <?php endif; ?>
        
        <div class="button-grid">
            <a href="modules/checks/new_check.php" class="btn btn-primary">
    <i class="fas fa-receipt"></i> Новый чек
</a>
            <a href="modules/shifts/" class="btn btn-secondary">Управление сменами</a>
            <a href="modules/checks/" class="btn btn-secondary">Оформление чеков</a>
            <a href="modules/history/" class="btn btn-secondary">Журнал операций</a>
            <a href="settings.php" class="btn btn-secondary">Настройки</a>
            
            <?php if ($_SESSION['permission_group'] === 'admin'): ?>
            <a href="modules/admin/devices.php" class="btn btn-admin">Устройства ККТ</a>
            <a href="modules/warehouse/view.php" class="btn btn-admin">Склад</a>
            <a href="modules/admin/divisions.php" class="btn btn-admin">Подразделения</a>
            <a href="modules/admin/nomenclature.php" class="btn btn-admin">Номенклатуры</a>
            <a href="modules/admin/monitoring.php" class="btn btn-admin">Мониторинг</a>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Модальное окно для нового чека -->
    <div id="checkModal" class="modal" style="display: none;">
        <div class="modal-content">
            <h2>Новый чек</h2>
            <select id="checkType">
                <option value="sale">Продажа</option>
                <option value="return">Возврат</option>
                <option value="correction">Коррекция</option>
            </select>
            <button onclick="selectItemsFromWarehouse()">Выбрать товары</button>
            <div id="checkItems"></div>
            <button onclick="printCheck()">Печатать чек</button>
        </div>
    </div>
    
    <script src="js/kkm.js"></script>
    <script src="js/main.js"></script>
</body>
</html>