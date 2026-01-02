<?php
require_once '../../includes/auth_check.php';

if ($_SESSION['permission_group'] !== 'admin') {
    header('Location: ../../index.php');
    exit();
}

// Получаем все подразделения
$stmt = $pdo->prepare("SELECT * FROM divisions ORDER BY name");
$stmt->execute();
$divisions = $stmt->fetchAll();

// Выбранное подразделение
$selected_division_id = $_GET['division_id'] ?? ($divisions[0]['id'] ?? null);

// Получаем смены выбранного подразделения
$shifts = [];
if ($selected_division_id) {
    $stmt = $pdo->prepare("
        SELECT 
            s.*,
            u.full_name as cashier_name,
            d.name as division_name,
            COUNT(c.id) as check_count,
            SUM(c.total_amount) as total_amount,
            SUM(c.cash_amount) as cash_amount,
            SUM(c.card_amount) as card_amount
        FROM shifts s
        LEFT JOIN users u ON s.user_id = u.id
        LEFT JOIN divisions d ON s.division_id = d.id
        LEFT JOIN checks c ON s.id = c.shift_id
        WHERE s.division_id = ?
        GROUP BY s.id
        ORDER BY s.opened_at DESC
        LIMIT 50
    ");
    $stmt->execute([$selected_division_id]);
    $shifts = $stmt->fetchAll();
}

// Текущая дата для фильтров
$current_date = date('Y-m-d');
$date_from = $_GET['date_from'] ?? date('Y-m-01'); // Первое число месяца
$date_to = $_GET['date_to'] ?? $current_date;
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Мониторинг смен - CRM KKM</title>
    <link rel="stylesheet" href="../../css/style.css">
    <style>
        .monitoring-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding: 20px;
            background: white;
            border-radius: 10px;
        }
        
        .date-filters {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .shift-timeline {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .timeline-item {
            display: flex;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .timeline-time {
            min-width: 120px;
            color: #666;
            font-size: 14px;
        }
        
        .timeline-content {
            flex: 1;
        }
        
        .timeline-status {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: bold;
            margin-right: 10px;
        }
        
        .status-open { background: #d4edda; color: #155724; }
        .status-closed { background: #f8d7da; color: #721c24; }
        
        .shift-details {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-top: 10px;
        }
        
        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px;
        }
        
        .detail-item {
            text-align: center;
        }
        
        .detail-item .value {
            font-size: 18px;
            font-weight: bold;
            color: #3498db;
        }
        
        .detail-item .label {
            font-size: 12px;
            color: #666;
        }
        
        .charts-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .chart-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .chart-placeholder {
            height: 250px;
            background: #f8f9fa;
            border-radius: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #666;
            font-size: 14px;
        }
        
        .shift-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .summary-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            text-align: center;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .summary-card .number {
            font-size: 32px;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .summary-card.today .number { color: #28a745; }
        .summary-card.week .number { color: #ffc107; }
        .summary-card.month .number { color: #17a2b8; }
        .summary-card.total .number { color: #3498db; }
        
        .export-section {
            text-align: right;
            margin-bottom: 20px;
        }
        
        .shift-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-chart-line"></i> Мониторинг смен</h1>
            <a href="../../index.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
        <!-- Фильтры -->
        <div class="monitoring-header">
            <div>
                <h2 style="margin: 0;">Мониторинг продаж</h2>
                <p style="color: #666; margin: 5px 0 0 0;">
                    Реальная информация о работе касс
                </p>
            </div>
            
            <div class="date-filters">
                <form method="GET" style="display: flex; gap: 10px; align-items: center;">
                    <div>
                        <select name="division_id" class="form-control" onchange="this.form.submit()">
                            <?php foreach ($divisions as $division): ?>
                            <option value="<?php echo $division['id']; ?>"
                                <?php echo $selected_division_id == $division['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($division['name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div>
                        <input type="date" name="date_from" class="form-control" 
                               value="<?php echo htmlspecialchars($date_from); ?>">
                    </div>
                    
                    <div style="color: #666;">по</div>
                    
                    <div>
                        <input type="date" name="date_to" class="form-control" 
                               value="<?php echo htmlspecialchars($date_to); ?>">
                    </div>
                    
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> Применить
                    </button>
                </form>
            </div>
        </div>
        
        <!-- Сводная статистика -->
        <div class="shift-summary">
            <?php
            // Рассчитываем статистику
            $today = date('Y-m-d');
            $week_ago = date('Y-m-d', strtotime('-7 days'));
            $month_ago = date('Y-m-d', strtotime('-30 days'));
            
            // Функция для получения статистики
            function getShiftStats($pdo, $division_id, $date_from, $date_to) {
                $stmt = $pdo->prepare("
                    SELECT 
                        COUNT(*) as shift_count,
                        SUM(total_cash) as total_cash,
                        SUM(total_card) as total_card,
                        SUM(total_checks) as total_checks
                    FROM shifts 
                    WHERE division_id = ? 
                    AND DATE(opened_at) BETWEEN ? AND ?
                ");
                $stmt->execute([$division_id, $date_from, $date_to]);
                return $stmt->fetch();
            }
            
            $stats_today = getShiftStats($pdo, $selected_division_id, $today, $today);
            $stats_week = getShiftStats($pdo, $selected_division_id, $week_ago, $today);
            $stats_month = getShiftStats($pdo, $selected_division_id, $month_ago, $today);
            $stats_total = getShiftStats($pdo, $selected_division_id, '2000-01-01', $today);
            ?>
            
            <div class="summary-card today">
                <div class="title">Сегодня</div>
                <div class="number"><?php echo number_format($stats_today['total_cash'] + $stats_today['total_card'], 2); ?> ₽</div>
                <div class="details"><?php echo $stats_today['shift_count']; ?> смен</div>
            </div>
            
            <div class="summary-card week">
                <div class="title">За неделю</div>
                <div class="number"><?php echo number_format($stats_week['total_cash'] + $stats_week['total_card'], 2); ?> ₽</div>
                <div class="details"><?php echo $stats_week['shift_count']; ?> смен</div>
            </div>
            
            <div class="summary-card month">
                <div class="title">За месяц</div>
                <div class="number"><?php echo number_format($stats_month['total_cash'] + $stats_month['total_card'], 2); ?> ₽</div>
                <div class="details"><?php echo $stats_month['shift_count']; ?> смен</div>
            </div>
            
            <div class="summary-card total">
                <div class="title">Всего</div>
                <div class="number"><?php echo number_format($stats_total['total_cash'] + $stats_total['total_card'], 2); ?> ₽</div>
                <div class="details"><?php echo $stats_total['shift_count']; ?> смен</div>
            </div>
        </div>
        
        <!-- Экспорт -->
        <div class="export-section">
            <button class="btn btn-success" onclick="exportShifts('excel')">
                <i class="fas fa-file-excel"></i> Экспорт в Excel
            </button>
            <button class="btn btn-primary" onclick="exportShifts('pdf')">
                <i class="fas fa-file-pdf"></i> Экспорт в PDF
            </button>
            <button class="btn btn-secondary" onclick="printReport()">
                <i class="fas fa-print"></i> Печать отчета
            </button>
        </div>
        
        <!-- Графики -->
        <div class="charts-container">
            <div class="chart-card">
                <h3><i class="fas fa-chart-bar"></i> Продажи по дням</h3>
                <div class="chart-placeholder">
                    График продаж по дням (требуется подключение Chart.js)
                </div>
            </div>
            
            <div class="chart-card">
                <h3><i class="fas fa-chart-pie"></i> Распределение оплат</h3>
                <div class="chart-placeholder">
                    Круговая диаграмма оплат (наличные/карта)
                </div>
            </div>
        </div>
        
        <!-- Таймлайн смен -->
        <div class="shift-timeline">
            <h2><i class="fas fa-history"></i> История смен</h2>
            
            <?php if (count($shifts) > 0): ?>
                <?php foreach ($shifts as $shift): ?>
                <div class="timeline-item">
                    <div class="timeline-time">
                        <?php echo date('d.m.Y H:i', strtotime($shift['opened_at'])); ?>
                        <?php if ($shift['closed_at']): ?>
                        <br><small>до <?php echo date('H:i', strtotime($shift['closed_at'])); ?></small>
                        <?php endif; ?>
                    </div>
                    
                    <div class="timeline-content">
                        <div>
                            <span class="timeline-status status-<?php echo $shift['status']; ?>">
                                <?php echo $shift['status'] === 'open' ? 'Открыта' : 'Закрыта'; ?>
                            </span>
                            <strong>Смена #<?php echo $shift['kkm_shift_number']; ?></strong>
                            <span style="color: #666; margin-left: 10px;">
                                Кассир: <?php echo htmlspecialchars($shift['cashier_name']); ?>
                            </span>
                        </div>
                        
                        <div class="shift-details">
                            <div class="details-grid">
                                <div class="detail-item">
                                    <div class="value"><?php echo $shift['check_count']; ?></div>
                                    <div class="label">Чеков</div>
                                </div>
                                <div class="detail-item">
                                    <div class="value"><?php echo number_format($shift['total_amount'] ?? 0, 2); ?> ₽</div>
                                    <div class="label">Общая сумма</div>
                                </div>
                                <div class="detail-item">
                                    <div class="value"><?php echo number_format($shift['cash_amount'] ?? 0, 2); ?> ₽</div>
                                    <div class="label">Наличные</div>
                                </div>
                                <div class="detail-item">
                                    <div class="value"><?php echo number_format($shift['card_amount'] ?? 0, 2); ?> ₽</div>
                                    <div class="label">Безналичные</div>
                                </div>
                            </div>
                            
                            <div class="shift-actions">
                                <button class="btn btn-sm btn-primary" onclick="viewShiftDetails(<?php echo $shift['id']; ?>)">
                                    <i class="fas fa-eye"></i> Детали смены
                                </button>
                                <button class="btn btn-sm btn-secondary" onclick="viewShiftChecks(<?php echo $shift['id']; ?>)">
                                    <i class="fas fa-receipt"></i> Чеки смены
                                </button>
                                <?php if ($_SESSION['permission_group'] === 'admin'): ?>
                                <button class="btn btn-sm btn-warning" onclick="forceCloseShift(<?php echo $shift['id']; ?>)">
                                    <i class="fas fa-door-closed"></i> Принудительно закрыть
                                </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="text-align: center; padding: 40px; color: #666;">
                    <i class="fas fa-history fa-3x" style="margin-bottom: 20px; color: #ddd;"></i>
                    <h3>Нет данных о сменах</h3>
                    <p>На выбранном подразделении еще не было смен</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Модальное окно деталей смены -->
    <div id="shiftDetailsModal" class="modal-overlay">
        <div class="modal-content" style="max-width: 800px;">
            <div class="modal-header">
                <h2><i class="fas fa-info-circle"></i> Детали смены</h2>
                <button class="close-modal" onclick="closeShiftDetailsModal()">&times;</button>
            </div>
            <div id="shiftDetailsContent" style="max-height: 70vh; overflow-y: auto;">
                <!-- Контент будет загружен динамически -->
            </div>
        </div>
    </div>
    
    <script>
        // Экспорт смен
        function exportShifts(format) {
            const params = new URLSearchParams(window.location.search);
            params.set('export', format);
            
            window.open('export_shifts.php?' + params.toString(), '_blank');
        }
        
        // Печать отчета
        function printReport() {
            window.print();
        }
        
        // Просмотр деталей смены
        function viewShiftDetails(shiftId) {
            const modal = document.getElementById('shiftDetailsModal');
            const content = document.getElementById('shiftDetailsContent');
            
            content.innerHTML = `
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-spinner fa-spin fa-2x"></i>
                    <p>Загрузка деталей смены...</p>
                </div>
            `;
            
            modal.style.display = 'flex';
            
            // Загрузка данных
            fetch(`get_shift_details.php?id=${shiftId}`)
                .then(response => response.text())
                .then(html => {
                    content.innerHTML = html;
                })
                .catch(error => {
                    content.innerHTML = `
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i> Ошибка загрузки: ${error.message}
                        </div>
                    `;
                });
        }
        
        // Закрыть модальное окно
        function closeShiftDetailsModal() {
            document.getElementById('shiftDetailsModal').style.display = 'none';
        }
        
        // Просмотр чеков смены
        function viewShiftChecks(shiftId) {
            window.open(`shift_checks.php?shift_id=${shiftId}`, '_blank');
        }
        
        // Принудительное закрытие смены
        function forceCloseShift(shiftId) {
            if (!confirm('Принудительно закрыть смену? Это действие нельзя отменить.')) {
                return;
            }
            
            fetch('force_close_shift.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ shift_id: shiftId })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Смена принудительно закрыта');
                    location.reload();
                } else {
                    alert('Ошибка: ' + (data.error || 'Неизвестная ошибка'));
                }
            })
            .catch(error => {
                alert('Ошибка сети: ' + error.message);
            });
        }
        
        // Автообновление данных каждые 60 секунд
        setInterval(() => {
            // Обновляем только если страница видима
            if (document.visibilityState === 'visible') {
                // Можно добавить обновление статистики без перезагрузки страницы
                console.log('Автообновление данных мониторинга...');
            }
        }, 60000);
    </script>
</body>
</html>