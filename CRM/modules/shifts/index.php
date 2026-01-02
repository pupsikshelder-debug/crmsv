<?php
require_once '../../includes/auth_check.php';

if ($_SESSION['permission_group'] !== 'admin') {
    header('Location: ../../index.php');
    exit();
}

// Обработка открытия новой смены
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'open_shift') {
    $divisionId = intval($_POST['division_id'] ?? 0);
    
    if ($divisionId <= 0) {
        $_SESSION['error'] = 'Выберите подразделение';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();
    }
    
    try {
        // Проверяем, есть ли уже открытая смена в этом подразделении
        $stmt = $pdo->prepare("SELECT id FROM shifts WHERE division_id = ? AND status = 'open'");
        $stmt->execute([$divisionId]);
        
        if ($stmt->fetch()) {
            $_SESSION['error'] = 'В этом подразделении уже есть открытая смена';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit();
        }
        
        // Получаем название подразделения
        $stmt = $pdo->prepare("SELECT name FROM divisions WHERE id = ?");
        $stmt->execute([$divisionId]);
        $division = $stmt->fetch();
        
        // Сохраняем данные для открытия в KKM
        $_SESSION['pending_kkm_open'] = [
            'division_id' => $divisionId,
            'division_name' => $division['name'] ?? 'Подразделение'
        ];
        
        $_SESSION['info'] = 'Подготовка к открытию смены...';
        
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Ошибка базы данных: ' . $e->getMessage();
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Обработка закрытия смены
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'close_shift') {
    $shiftId = intval($_POST['shift_id'] ?? 0);
    
    if ($shiftId <= 0) {
        $_SESSION['error'] = 'Неверные параметры смены';
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit();
    }
    
    try {
        // Получаем данные смены
        $stmt = $pdo->prepare("
            SELECT s.*, u.full_name, d.name as division_name
            FROM shifts s
            LEFT JOIN users u ON s.user_id = u.id
            LEFT JOIN divisions d ON s.division_id = d.id
            WHERE s.id = ? AND s.status = 'open'
        ");
        $stmt->execute([$shiftId]);
        $shift = $stmt->fetch();
        
        if (!$shift) {
            $_SESSION['error'] = 'Смена не найдена или уже закрыта';
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit();
        }
        
        // Сохраняем данные для закрытия в KKM
        $_SESSION['pending_kkm_close'] = [
            'shift_id' => $shiftId,
            'division_name' => $shift['division_name'],
            'cashier_name' => $shift['full_name'],
            'division_id' => $shift['division_id']
        ];
        
        $_SESSION['info'] = 'Подготовка к закрытию смены в ККТ...';
        
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Ошибка базы данных: ' . $e->getMessage();
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Обработка успешного открытия смены в KKM
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm_shift_open') {
    $divisionId = intval($_POST['division_id'] ?? 0);
    $kkmData = $_POST['kkm_data'] ?? '{}';
    
    if ($divisionId <= 0) {
        echo json_encode(['success' => false, 'error' => 'Неверные параметры']);
        exit();
    }
    
    try {
        // Парсим данные от KKM
        $kkmDataArray = json_decode($kkmData, true);
        
        // Создаем смену в базе
        $stmt = $pdo->prepare("
            INSERT INTO shifts (user_id, division_id, kkm_shift_number, opened_at, status)
            VALUES (?, ?, ?, NOW(), 'open')
        ");
        
        // Используем номер смены из KKM или 0
        $kkmShiftNumber = $kkmDataArray['sessionNumber'] ?? 0;
        $stmt->execute([$_SESSION['user_id'], $divisionId, $kkmShiftNumber]);
        $shiftId = $pdo->lastInsertId();
        
        // Логируем операцию
        $stmt = $pdo->prepare("
            INSERT INTO operation_log (user_id, action, details, ip_address)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            'shift_opened_kkm',
            'Смена #' . $shiftId . ' открыта в ККТ. Номер смены в ККТ: ' . $kkmShiftNumber,
            $_SERVER['REMOTE_ADDR']
        ]);
        
        echo json_encode([
            'success' => true, 
            'message' => 'Смена успешно открыта',
            'shift_id' => $shiftId,
            'kkm_shift_number' => $kkmShiftNumber
        ]);
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'Ошибка базы данных: ' . $e->getMessage()]);
    }
    exit();
}

// Обработка успешного закрытия смены в KKM
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm_shift_close') {
    $shiftId = intval($_POST['shift_id'] ?? 0);
    $kkmData = $_POST['kkm_data'] ?? '{}';
    
    if ($shiftId <= 0) {
        echo json_encode(['success' => false, 'error' => 'Неверные параметры']);
        exit();
    }
    
    try {
        // Парсим данные от KKM
        $kkmDataArray = json_decode($kkmData, true);
        
        // Обновляем смену как закрытую
        $stmt = $pdo->prepare("
            UPDATE shifts 
            SET closed_at = NOW(), 
                status = 'closed',
                kkm_shift_number = ?
            WHERE id = ? AND status = 'open'
        ");
        
        $kkmShiftNumber = $kkmDataArray['sessionNumber'] ?? 0;
        $stmt->execute([$kkmShiftNumber, $shiftId]);
        
        if ($stmt->rowCount() > 0) {
            // Логируем операцию
            $stmt = $pdo->prepare("
                INSERT INTO operation_log (user_id, action, details, ip_address)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                'shift_closed_kkm',
                'Смена #' . $shiftId . ' закрыта в ККТ. Номер смены в ККТ: ' . $kkmShiftNumber,
                $_SERVER['REMOTE_ADDR']
            ]);
            
            echo json_encode([
                'success' => true, 
                'message' => 'Смена успешно закрыта',
                'shift_id' => $shiftId,
                'kkm_shift_number' => $kkmShiftNumber
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Смена не найдена или уже закрыта']);
        }
        
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'Ошибка базы данных: ' . $e->getMessage()]);
    }
    exit();
}

// Получение смен из базы данных
function getShifts() {
    global $pdo;
    
    $stmt = $pdo->prepare("
        SELECT 
            s.*, 
            u.full_name as cashier_name,
            d.name as division_name
        FROM shifts s
        LEFT JOIN users u ON s.user_id = u.id
        LEFT JOIN divisions d ON s.division_id = d.id
        ORDER BY s.opened_at DESC
        LIMIT 100
    ");
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Получаем список смен
$shifts = getShifts();

// Получаем список подразделений для выпадающего списка
$stmt = $pdo->query("SELECT id, name FROM divisions ORDER BY name");
$divisions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Статистика
$openShifts = array_filter($shifts, fn($s) => $s['status'] === 'open');
$closedShifts = array_filter($shifts, fn($s) => $s['status'] === 'closed');
$totalRevenue = array_sum(array_column($shifts, 'total_cash')) + array_sum(array_column($shifts, 'total_card'));
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Смены - CRM KKM</title>
    <link rel="stylesheet" href="../../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- ОБЯЗАТЕЛЬНО для работы расширения KKM Server -->
    <script>var KkmServerAddIn = {};</script>
    <style>
        /* Стили остаются такими же */
        .stats-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; border-radius: 10px; padding: 20px; text-align: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); border-left: 4px solid #3498db; }
        .stat-card.success { border-left-color: #2ecc71; }
        .stat-card.warning { border-left-color: #f39c12; }
        .stat-card.danger { border-left-color: #e74c3c; }
        .stat-value { font-size: 36px; font-weight: bold; margin: 10px 0; }
        .shift-card { background: white; border-radius: 10px; padding: 20px; margin-bottom: 15px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .shift-open { border-left: 4px solid #2ecc71; }
        .shift-closed { border-left: 4px solid #95a5a6; }
        .shift-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
        .shift-meta { display: flex; gap: 15px; color: #7f8c8d; font-size: 14px; margin-top: 10px; }
        .shift-totals { background: #f8f9fa; padding: 15px; border-radius: 8px; margin-top: 15px; display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; }
        .total-item { text-align: center; }
        .total-label { font-size: 12px; color: #7f8c8d; margin-bottom: 5px; }
        .total-value { font-size: 20px; font-weight: bold; color: #2c3e50; }
        .empty-state { text-align: center; padding: 50px; color: #666; }
        .badge { padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; margin-left: 10px; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-secondary { background: #e2e3e5; color: #383d41; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-warning { background: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
        .alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .btn { padding: 10px 20px; border: none; border-radius: 5px; cursor: pointer; font-size: 14px; font-weight: 600; display: inline-flex; align-items: center; gap: 8px; transition: all 0.3s; }
        .btn-primary { background: #3498db; color: white; }
        .btn-primary:hover { background: #2980b9; }
        .btn-success { background: #2ecc71; color: white; }
        .btn-success:hover { background: #27ae60; }
        .btn-danger { background: #e74c3c; color: white; }
        .btn-danger:hover { background: #c0392b; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; padding-bottom: 15px; border-bottom: 2px solid #eee; }
        .container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        
        /* Модальное окно */
        .kkm-modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
        .kkm-modal-content { background: white; border-radius: 10px; padding: 30px; max-width: 500px; width: 90%; }
        .kkm-status { text-align: center; margin: 20px 0; }
        .kkm-spinner { font-size: 40px; color: #3498db; margin-bottom: 15px; }
        
        /* Форма открытия смены */
        .open-shift-form { 
            background: white; 
            border-radius: 10px; 
            padding: 25px; 
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #2c3e50; }
        .form-control { 
            width: 100%; 
            padding: 10px 15px; 
            border: 1px solid #ddd; 
            border-radius: 5px; 
            font-size: 16px;
            box-sizing: border-box;
        }
        
        .form-actions { 
            display: flex; 
            justify-content: flex-end; 
            gap: 15px; 
            margin-top: 25px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-clock"></i> Управление сменами</h1>
            <a href="../../index.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
        <?php if (isset($_SESSION['info'])): ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> <?php echo $_SESSION['info']; ?>
                <?php unset($_SESSION['info']); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $_SESSION['success']; ?>
                <?php unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo $_SESSION['error']; ?>
                <?php unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>
        
        <!-- Модальное окно для работы с KKM -->
        <div id="kkmModal" class="kkm-modal">
            <div class="kkm-modal-content">
                <h3><i class="fas fa-cash-register"></i> <span id="kkmModalTitle">Работа с ККТ</span></h3>
                <div class="kkm-status">
                    <div class="kkm-spinner">
                        <i class="fas fa-spinner fa-spin"></i>
                    </div>
                    <p id="kkmStatusText">Подготовка...</p>
                    <p id="kkmDetails" style="font-size: 14px; color: #666;"></p>
                </div>
                <div id="kkmResult" style="display: none;">
                    <div class="alert alert-success" id="kkmSuccess" style="display: none;">
                        <i class="fas fa-check-circle"></i> <span id="kkmSuccessMessage"></span>
                    </div>
                    <div class="alert alert-danger" id="kkmError" style="display: none;">
                        <i class="fas fa-times-circle"></i> <span id="kkmErrorMessage"></span>
                    </div>
                </div>
                <div style="text-align: center; margin-top: 20px;">
                    <button id="kkmCloseBtn" class="btn btn-primary" onclick="closeKkmModal()" style="display: none;">
                        <i class="fas fa-times"></i> Закрыть
                    </button>
                </div>
            </div>
        </div>
        
        <!-- Форма открытия новой смены -->
        <div class="open-shift-form">
            <h3><i class="fas fa-plus-circle"></i> Открыть новую смену</h3>
            
            <form method="POST" id="openShiftForm">
                <input type="hidden" name="action" value="open_shift">
                
                <div class="form-group">
                    <label for="division_id"><i class="fas fa-store"></i> Подразделение:</label>
                    <select name="division_id" id="division_id" class="form-control" required>
                        <option value="">-- Выберите подразделение --</option>
                        <?php foreach ($divisions as $division): ?>
                        <option value="<?php echo $division['id']; ?>">
                            <?php echo htmlspecialchars($division['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Кассир:</label>
                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($_SESSION['user_name'] ?? 'Кассир'); ?>" readonly>
                    <small class="text-muted">Вы вошли как: <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Пользователь'); ?></small>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-door-open"></i> Открыть смену
                    </button>
                </div>
            </form>
        </div>
        
        <!-- Статистика -->
        <div class="stats-cards">
            <div class="stat-card">
                <i class="fas fa-clock fa-2x" style="color: #3498db;"></i>
                <div class="stat-value"><?php echo count($shifts); ?></div>
                <div>Всего смен</div>
            </div>
            
            <div class="stat-card success">
                <i class="fas fa-door-open fa-2x" style="color: #2ecc71;"></i>
                <div class="stat-value"><?php echo count($openShifts); ?></div>
                <div>Открытые смены</div>
            </div>
            
            <div class="stat-card warning">
                <i class="fas fa-door-closed fa-2x" style="color: #f39c12;"></i>
                <div class="stat-value"><?php echo count($closedShifts); ?></div>
                <div>Закрытые смены</div>
            </div>
            
            <div class="stat-card danger">
                <i class="fas fa-money-bill-wave fa-2x" style="color: #e74c3c;"></i>
                <div class="stat-value"><?php echo number_format($totalRevenue, 0, '.', ' '); ?> ₽</div>
                <div>Общая выручка</div>
            </div>
        </div>
        
        <!-- Список смен -->
        <div id="shiftsList">
            <?php if (count($shifts) > 0): ?>
                <?php foreach ($shifts as $shift): ?>
                <div class="shift-card shift-<?php echo $shift['status']; ?>">
                    <div class="shift-header">
                        <div>
                            <h3 style="margin: 0; display: flex; align-items: center;">
                                Смена #<?php echo $shift['id']; ?>
                                <?php if ($shift['status'] === 'open'): ?>
                                <span class="badge badge-success">Открыта</span>
                                <?php else: ?>
                                <span class="badge badge-secondary">Закрыта</span>
                                <?php endif; ?>
                                <?php if ($shift['kkm_shift_number']): ?>
                                <span class="badge badge-info">
                                    ККТ: <?php echo $shift['kkm_shift_number']; ?>
                                </span>
                                <?php endif; ?>
                            </h3>
                            <div class="shift-meta">
                                <span><i class="fas fa-user"></i> Кассир: <?php echo htmlspecialchars($shift['cashier_name']); ?></span>
                                <span><i class="fas fa-store"></i> Подразделение: <?php echo htmlspecialchars($shift['division_name']); ?></span>
                                <span><i class="fas fa-calendar"></i> Открыта: <?php echo date('d.m.Y H:i', strtotime($shift['opened_at'])); ?></span>
                                <?php if ($shift['closed_at']): ?>
                                <span><i class="fas fa-calendar-times"></i> Закрыта: <?php echo date('d.m.Y H:i', strtotime($shift['closed_at'])); ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                        
                        <div>
                            <?php if ($shift['status'] === 'open'): ?>
                            <form method="POST" class="close-shift-form" 
                                  data-shift-id="<?php echo $shift['id']; ?>" 
                                  data-division-id="<?php echo $shift['division_id']; ?>"
                                  data-division-name="<?php echo htmlspecialchars($shift['division_name']); ?>" 
                                  data-cashier-name="<?php echo htmlspecialchars($shift['cashier_name']); ?>">
                                <input type="hidden" name="action" value="close_shift">
                                <input type="hidden" name="shift_id" value="<?php echo $shift['id']; ?>">
                                <button type="button" class="btn btn-danger close-shift-btn">
                                    <i class="fas fa-door-closed"></i> Закрыть смену
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <?php if ($shift['total_cash'] > 0 || $shift['total_card'] > 0): ?>
                    <div class="shift-totals">
                        <div class="total-item">
                            <div class="total-label">Наличные</div>
                            <div class="total-value"><?php echo number_format($shift['total_cash'], 2, '.', ' '); ?> ₽</div>
                        </div>
                        <div class="total-item">
                            <div class="total-label">Безналичные</div>
                            <div class="total-value"><?php echo number_format($shift['total_card'], 2, '.', ' '); ?> ₽</div>
                        </div>
                        <div class="total-item">
                            <div class="total-label">Всего</div>
                            <div class="total-value"><?php echo number_format($shift['total_cash'] + $shift['total_card'], 2, '.', ' '); ?> ₽</div>
                        </div>
                        <div class="total-item">
                            <div class="total-label">Чеков</div>
                            <div class="total-value"><?php echo $shift['total_checks']; ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-clock fa-3x" style="margin-bottom: 20px; color: #ddd;"></i>
                    <h3>Нет открытых смен</h3>
                    <p>Используйте форму выше, чтобы открыть первую смену</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // Функция для генерации GUID
        function guid() {
            function S4() {
                return (((1 + Math.random()) * 0x10000) | 0).toString(16).substring(1);
            }
            return (S4() + S4() + "-" + S4() + "-" + S4() + "-" + S4() + "-" + S4() + S4() + S4());
        }
        
        // Функция открытия смены в KKM Server
        function openShiftInKKM(divisionName) {
            return new Promise((resolve, reject) => {
                try {
                    // Проверяем, установлено ли расширение
                    if (typeof KkmServer === 'undefined') {
                        reject('Расширение KKM Server не найдено. Установите расширение и обновите страницу.');
                        return;
                    }
                    
                    // Подготавливаем команду для открытия смены
                    const command = {
                        Command: "OpenShift",
                        NumDevice: 0, // 0 = первое доступное устройство
                        InnKkm: "",
                        TaxVariant: "",
                        CashierName: "<?php echo $_SESSION['full_name'] ?? 'Кассир'; ?>",
                        CashierVATIN: "",
                        NotPrint: false,
                        IdCommand: guid(),
                        Timeout: 60
                    };
                    
                    console.log("Отправка команды открытия смены в KKM Server:", command);
                    
                    // Вызываем команду через расширение
                    KkmServer.Execute(function(result) {
                        console.log("KKM Server ответ на открытие:", result);
                        
                        // Проверяем различные форматы ответа
                        if (result.Status === 0 || result.Status === "0") {
                            // Успех
                            const responseData = {
                                success: true,
                                sessionNumber: result.SessionNumber || result.sessionNumber || 0,
                                checkNumber: result.CheckNumber || result.checkNumber || 0,
                                qrCode: result.QRCode || result.qrCode || '',
                                error: result.Error || result.error || ''
                            };
                            resolve(responseData);
                        } else if (result.Status === 1 || result.Status === "1") {
                            // В процессе выполнения
                            setTimeout(() => {
                                checkKkmCommandStatus(command.IdCommand)
                                    .then(resolve)
                                    .catch(reject);
                            }, 2000);
                        } else {
                            // Ошибка
                            const errorMsg = result.Error || result.error || 
                                            result.Message || result.message || 
                                            'Неизвестная ошибка ККТ';
                            reject(errorMsg);
                        }
                    }, command);
                    
                } catch (error) {
                    console.error("Ошибка выполнения команды:", error);
                    reject('Ошибка выполнения команды: ' + error.message);
                }
            });
        }
        
        // Функция закрытия смены в KKM Server
        function closeShiftInKKM(divisionName, cashierName) {
            return new Promise((resolve, reject) => {
                try {
                    // Проверяем, установлено ли расширение
                    if (typeof KkmServer === 'undefined') {
                        reject('Расширение KKM Server не найдено. Установите расширение и обновите страницу.');
                        return;
                    }
                    
                    // Подготавливаем команду для закрытия смены
                    const command = {
                        Command: "CloseShift",
                        NumDevice: 0, // 0 = первое доступное устройство
                        InnKkm: "",
                        TaxVariant: "",
                        CashierName: cashierName || "Кассир",
                        CashierVATIN: "",
                        NotPrint: false,
                        IdCommand: guid(),
                        Timeout: 60
                    };
                    
                    console.log("Отправка команды закрытия смены в KKM Server:", command);
                    
                    // Вызываем команду через расширение
                    KkmServer.Execute(function(result) {
                        console.log("KKM Server ответ на закрытие:", result);
                        
                        // Проверяем различные форматы ответа
                        if (result.Status === 0 || result.Status === "0") {
                            // Успех
                            const responseData = {
                                success: true,
                                sessionNumber: result.SessionNumber || result.sessionNumber || 0,
                                checkNumber: result.CheckNumber || result.checkNumber || 0,
                                qrCode: result.QRCode || result.qrCode || '',
                                error: result.Error || result.error || ''
                            };
                            resolve(responseData);
                        } else if (result.Status === 1 || result.Status === "1") {
                            // В процессе выполнения
                            setTimeout(() => {
                                checkKkmCommandStatus(command.IdCommand)
                                    .then(resolve)
                                    .catch(reject);
                            }, 2000);
                        } else {
                            // Ошибка
                            const errorMsg = result.Error || result.error || 
                                            result.Message || result.message || 
                                            'Неизвестная ошибка ККТ';
                            reject(errorMsg);
                        }
                    }, command);
                    
                } catch (error) {
                    console.error("Ошибка выполнения команды:", error);
                    reject('Ошибка выполнения команды: ' + error.message);
                }
            });
        }
        
        // Функция проверки статуса команды
        function checkKkmCommandStatus(commandId) {
            return new Promise((resolve, reject) => {
                const checkCommand = {
                    Command: "GetRezult",
                    IdCommand: commandId
                };
                
                KkmServer.Execute(function(result) {
                    console.log("Проверка статуса команды:", result);
                    
                    if (result.Status === 0 || result.Status === "0") {
                        const responseData = {
                            success: true,
                            sessionNumber: result.SessionNumber || result.sessionNumber || 0,
                            checkNumber: result.CheckNumber || result.checkNumber || 0
                        };
                        resolve(responseData);
                    } else if (result.Status === 1 || result.Status === "1") {
                        // Еще выполняется
                        setTimeout(() => {
                            checkKkmCommandStatus(commandId)
                                .then(resolve)
                                .catch(reject);
                        }, 1000);
                    } else {
                        const errorMsg = result.Error || result.error || 'Ошибка при выполнении команды';
                        reject(errorMsg);
                    }
                }, checkCommand);
            });
        }
        
        // Модальное окно для открытия смены
        function showKkmModalOpen(divisionId, divisionName) {
            const modal = document.getElementById('kkmModal');
            modal.style.display = 'flex';
            document.getElementById('kkmModalTitle').textContent = 'Открытие смены в ККТ';
            document.getElementById('kkmStatusText').textContent = 'Открытие смены в ККТ...';
            document.getElementById('kkmDetails').textContent = `Подразделение: ${divisionName}`;
            
            // Запускаем открытие смены в KKM
            openShiftInKKM(divisionName)
                .then(result => {
                    console.log("Успешный ответ от KKM на открытие:", result);
                    
                    // Обновляем интерфейс
                    document.getElementById('kkmStatusText').textContent = 'Смена открыта в ККТ!';
                    document.querySelector('.kkm-spinner').innerHTML = '<i class="fas fa-check-circle"></i>';
                    document.querySelector('.kkm-spinner').style.color = '#2ecc71';
                    
                    // Отправляем данные на сервер для сохранения в БД
                    return confirmShiftOpenOnServer(divisionId, result);
                })
                .then(serverResult => {
                    console.log("Ответ от сервера на открытие:", serverResult);
                    
                    if (serverResult.success) {
                        // Показываем успех
                        document.getElementById('kkmResult').style.display = 'block';
                        document.getElementById('kkmSuccess').style.display = 'block';
                        document.getElementById('kkmSuccessMessage').textContent = 
                            `Смена #${serverResult.shift_id} успешно открыта! Номер смены в ККТ: ${serverResult.kkm_shift_number || 'не указан'}`;
                        
                        // Обновляем страницу через 2 секунды
                        setTimeout(() => {
                            window.location.reload();
                        }, 2000);
                        
                    } else {
                        throw new Error(serverResult.error || 'Ошибка сохранения в базу данных');
                    }
                })
                .catch(error => {
                    console.error("Ошибка при открытии смены:", error);
                    
                    document.getElementById('kkmStatusText').textContent = 'Ошибка открытия смены';
                    document.querySelector('.kkm-spinner').innerHTML = '<i class="fas fa-times-circle"></i>';
                    document.querySelector('.kkm-spinner').style.color = '#e74c3c';
                    
                    // Показываем ошибку
                    document.getElementById('kkmResult').style.display = 'block';
                    document.getElementById('kkmError').style.display = 'block';
                    document.getElementById('kkmErrorMessage').textContent = error.toString();
                    
                    // Показываем кнопку закрытия
                    document.getElementById('kkmCloseBtn').style.display = 'inline-block';
                });
        }
        
        // Модальное окно для закрытия смены
        function showKkmModalClose(shiftId, divisionId, divisionName, cashierName) {
            const modal = document.getElementById('kkmModal');
            modal.style.display = 'flex';
            document.getElementById('kkmModalTitle').textContent = 'Закрытие смены в ККТ';
            document.getElementById('kkmStatusText').textContent = 'Закрытие смены в ККТ...';
            document.getElementById('kkmDetails').textContent = 
                `Смена #${shiftId}, Подразделение: ${divisionName}`;
            
            // Запускаем закрытие смены в KKM
            closeShiftInKKM(divisionName, cashierName)
                .then(result => {
                    console.log("Успешный ответ от KKM на закрытие:", result);
                    
                    // Обновляем интерфейс
                    document.getElementById('kkmStatusText').textContent = 'Смена закрыта в ККТ!';
                    document.querySelector('.kkm-spinner').innerHTML = '<i class="fas fa-check-circle"></i>';
                    document.querySelector('.kkm-spinner').style.color = '#2ecc71';
                    
                    // Отправляем данные на сервер для обновления БД
                    return confirmShiftCloseOnServer(shiftId, result);
                })
                .then(serverResult => {
                    console.log("Ответ от сервера на закрытие:", serverResult);
                    
                    if (serverResult.success) {
                        // Показываем успех
                        document.getElementById('kkmResult').style.display = 'block';
                        document.getElementById('kkmSuccess').style.display = 'block';
                        document.getElementById('kkmSuccessMessage').textContent = 
                            `Смена #${shiftId} успешно закрыта! Номер смены в ККТ: ${serverResult.kkm_shift_number || 'не указан'}`;
                        
                        // Обновляем страницу через 2 секунды
                        setTimeout(() => {
                            window.location.reload();
                        }, 2000);
                        
                    } else {
                        throw new Error(serverResult.error || 'Ошибка обновления базы данных');
                    }
                })
                .catch(error => {
                    console.error("Ошибка при закрытии смены:", error);
                    
                    document.getElementById('kkmStatusText').textContent = 'Ошибка закрытия смены';
                    document.querySelector('.kkm-spinner').innerHTML = '<i class="fas fa-times-circle"></i>';
                    document.querySelector('.kkm-spinner').style.color = '#e74c3c';
                    
                    // Показываем ошибку
                    document.getElementById('kkmResult').style.display = 'block';
                    document.getElementById('kkmError').style.display = 'block';
                    document.getElementById('kkmErrorMessage').textContent = error.toString();
                    
                    // Показываем кнопку закрытия
                    document.getElementById('kkmCloseBtn').style.display = 'inline-block';
                });
        }
        
        // Отправка подтверждения открытия на сервер
        function confirmShiftOpenOnServer(divisionId, kkmData) {
            return new Promise((resolve, reject) => {
                const formData = new FormData();
                formData.append('action', 'confirm_shift_open');
                formData.append('division_id', divisionId);
                formData.append('kkm_data', JSON.stringify(kkmData));
                
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    resolve(data);
                })
                .catch(error => {
                    reject('Ошибка связи с сервером: ' + error.message);
                });
            });
        }
        
        // Отправка подтверждения закрытия на сервер
        function confirmShiftCloseOnServer(shiftId, kkmData) {
            return new Promise((resolve, reject) => {
                const formData = new FormData();
                formData.append('action', 'confirm_shift_close');
                formData.append('shift_id', shiftId);
                formData.append('kkm_data', JSON.stringify(kkmData));
                
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    resolve(data);
                })
                .catch(error => {
                    reject('Ошибка связи с сервером: ' + error.message);
                });
            });
        }
        
        function closeKkmModal() {
            document.getElementById('kkmModal').style.display = 'none';
            window.location.reload();
        }
        
        // Обработка формы открытия смены
        document.getElementById('openShiftForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const divisionId = document.getElementById('division_id').value;
            const divisionName = document.getElementById('division_id').selectedOptions[0].text;
            
            if (!divisionId) {
                alert('Выберите подразделение');
                return;
            }
            
            if (!confirm(`Открыть смену в подразделении "${divisionName}"?`)) {
                return;
            }
            
            // Сначала отправляем форму (чтобы сохранить pending состояние)
            this.submit();
        });
        
        // Обработка кнопок закрытия смены
        document.addEventListener('DOMContentLoaded', function() {
            const closeButtons = document.querySelectorAll('.close-shift-btn');
            
            closeButtons.forEach(btn => {
                btn.addEventListener('click', function() {
                    const form = this.closest('.close-shift-form');
                    const shiftId = form.getAttribute('data-shift-id');
                    const divisionId = form.getAttribute('data-division-id');
                    const divisionName = form.getAttribute('data-division-name');
                    const cashierName = form.getAttribute('data-cashier-name');
                    
                    if (!confirm(`Закрыть смену #${shiftId} в подразделении "${divisionName}"?`)) {
                        return;
                    }
                    
                    // Сначала отправляем форму (чтобы сохранить pending состояние)
                    form.submit();
                });
            });
        });
        
        // Автоматически открываем модальное окно, если есть ожидающая операция
        <?php if (isset($_SESSION['pending_kkm_open'])): ?>
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(() => {
                const pending = <?php echo json_encode($_SESSION['pending_kkm_open']); ?>;
                showKkmModalOpen(pending.division_id, pending.division_name);
                <?php unset($_SESSION['pending_kkm_open']); ?>
            }, 500);
        });
        <?php endif; ?>
        
        <?php if (isset($_SESSION['pending_kkm_close'])): ?>
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(() => {
                const pending = <?php echo json_encode($_SESSION['pending_kkm_close']); ?>;
                showKkmModalClose(
                    pending.shift_id,
                    pending.division_id,
                    pending.division_name, 
                    pending.cashier_name
                );
                <?php unset($_SESSION['pending_kkm_close']); ?>
            }, 500);
        });
        <?php endif; ?>
    </script>
</body>
</html>