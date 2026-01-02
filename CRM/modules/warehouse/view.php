<?php
require_once '../../includes/auth_check.php';

if ($_SESSION['permission_group'] !== 'admin') {
    header('Location: ../../index.php');
    exit();
}

// Получаем товары на складе с группировкой по номенклатуре
$stmt = $pdo->prepare("
    SELECT 
        w.id as warehouse_id,
        w.name as warehouse_name,
        d.name as division_name,
        n.id as nomenclature_id,
        n.name as nomenclature_name,
        n.barcode,
        n.description,
        SUM(wi.quantity) as total_quantity,
        AVG(wi.price) as avg_price,
        MAX(wi.created_at) as last_received
    FROM warehouses w
    LEFT JOIN divisions d ON w.division_id = d.id
    LEFT JOIN warehouse_items wi ON w.id = wi.warehouse_id
    LEFT JOIN nomenclatures n ON wi.nomenclature_id = n.id
    WHERE wi.quantity > 0
    GROUP BY w.id, n.id
    ORDER BY w.name, n.name
");
$stmt->execute();
$warehouseItems = $stmt->fetchAll();

// Получаем статистику
$totalItems = 0;
$totalValue = 0;
$warehouses = [];

foreach ($warehouseItems as $item) {
    $totalItems += $item['total_quantity'];
    $totalValue += $item['total_quantity'] * $item['avg_price'];
    
    $warehouseId = $item['warehouse_id'];
    if (!isset($warehouses[$warehouseId])) {
        $warehouses[$warehouseId] = [
            'name' => $item['warehouse_name'],
            'division' => $item['division_name'],
            'item_count' => 0,
            'total_quantity' => 0,
            'total_value' => 0
        ];
    }
    
    $warehouses[$warehouseId]['item_count']++;
    $warehouses[$warehouseId]['total_quantity'] += $item['total_quantity'];
    $warehouses[$warehouseId]['total_value'] += $item['total_quantity'] * $item['avg_price'];
}

// Получаем список складов для фильтрации
$stmt = $pdo->query("
    SELECT w.*, d.name as division_name 
    FROM warehouses w 
    LEFT JOIN divisions d ON w.division_id = d.id 
    ORDER BY w.name
");
$allWarehouses = $stmt->fetchAll();

// Получаем список номенклатур для фильтрации
$stmt = $pdo->query("SELECT id, name, barcode FROM nomenclatures ORDER BY name");
$allNomenclatures = $stmt->fetchAll();

// Фильтрация
$warehouseFilter = $_GET['warehouse_id'] ?? '';
$nomenclatureFilter = $_GET['nomenclature_id'] ?? '';
$searchTerm = $_GET['search'] ?? '';

if ($warehouseFilter || $nomenclatureFilter || $searchTerm) {
    $filteredItems = [];
    
    foreach ($warehouseItems as $item) {
        $match = true;
        
        if ($warehouseFilter && $item['warehouse_id'] != $warehouseFilter) {
            $match = false;
        }
        
        if ($nomenclatureFilter && $item['nomenclature_id'] != $nomenclatureFilter) {
            $match = false;
        }
        
        if ($searchTerm) {
            $searchLower = mb_strtolower($searchTerm, 'UTF-8');
            $itemName = mb_strtolower($item['nomenclature_name'], 'UTF-8');
            $itemBarcode = mb_strtolower($item['barcode'], 'UTF-8');
            $itemDescription = mb_strtolower($item['description'], 'UTF-8');
            
            if (strpos($itemName, $searchLower) === false && 
                strpos($itemBarcode, $searchLower) === false &&
                strpos($itemDescription, $searchLower) === false) {
                $match = false;
            }
        }
        
        if ($match) {
            $filteredItems[] = $item;
        }
    }
    
    $warehouseItems = $filteredItems;
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Склад - Просмотр товаров</title>
    <link rel="stylesheet" href="../../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .container { max-width: 1400px; margin: 0 auto; padding: 20px; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .btn { padding: 10px 20px; border-radius: 5px; cursor: pointer; border: none; display: inline-flex; align-items: center; gap: 8px; font-weight: 600; transition: all 0.3s; }
        .btn-primary { background: #3498db; color: white; }
        .btn-primary:hover { background: #2980b9; }
        .btn-success { background: #2ecc71; color: white; }
        .btn-success:hover { background: #27ae60; }
        .btn-danger { background: #e74c3c; color: white; }
        .btn-danger:hover { background: #c0392b; }
        .btn-warning { background: #f39c12; color: white; }
        .btn-warning:hover { background: #d68910; }
        
        /* Статистика */
        .stats-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; border-radius: 10px; padding: 20px; text-align: center; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .stat-card.primary { border-left: 4px solid #3498db; }
        .stat-card.success { border-left: 4px solid #2ecc71; }
        .stat-card.warning { border-left: 4px solid #f39c12; }
        .stat-card.danger { border-left: 4px solid #e74c3c; }
        .stat-value { font-size: 36px; font-weight: bold; margin: 10px 0; color: #2c3e50; }
        .stat-label { color: #7f8c8d; font-size: 14px; }
        
        /* Панель действий */
        .action-panel { background: white; border-radius: 10px; padding: 25px; margin-bottom: 30px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .action-buttons { display: flex; gap: 15px; flex-wrap: wrap; }
        
        /* Фильтры */
        .filter-panel { background: #f8f9fa; border-radius: 10px; padding: 20px; margin-bottom: 30px; }
        .filter-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px; align-items: end; }
        .form-group { margin-bottom: 0; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #2c3e50; }
        .form-control { width: 100%; padding: 10px 15px; border: 1px solid #ddd; border-radius: 5px; font-size: 14px; box-sizing: border-box; }
        
        /* Таблица */
        .warehouse-table { width: 100%; border-collapse: collapse; background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .warehouse-table th { background: #2c3e50; color: white; padding: 15px; text-align: left; font-weight: 600; }
        .warehouse-table td { padding: 15px; border-bottom: 1px solid #eee; }
        .warehouse-table tr:hover { background: #f9f9f9; }
        .warehouse-table tr:last-child td { border-bottom: none; }
        
        /* Бейджи */
        .badge { display: inline-block; padding: 4px 10px; border-radius: 12px; font-size: 12px; font-weight: 600; }
        .badge-success { background: #d4edda; color: #155724; }
        .badge-warning { background: #fff3cd; color: #856404; }
        .badge-info { background: #d1ecf1; color: #0c5460; }
        
        /* Карточки складов */
        .warehouse-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .warehouse-card { background: white; border-radius: 10px; padding: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); border-left: 4px solid #3498db; }
        .warehouse-card h3 { margin: 0 0 15px 0; color: #2c3e50; }
        .warehouse-card .stats { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin: 15px 0; }
        .warehouse-card .stat { text-align: center; }
        .warehouse-card .stat-value { font-size: 24px; margin: 5px 0; }
        .warehouse-card .stat-label { font-size: 12px; color: #7f8c8d; }
        
        /* Алерты */
        .alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .alert-warning { background: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
        
        /* Адаптивность */
        @media (max-width: 768px) {
            .warehouse-table { display: block; overflow-x: auto; }
            .action-buttons { flex-direction: column; }
            .action-buttons .btn { width: 100%; justify-content: center; }
            .filter-form { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-warehouse"></i> Управление складом</h1>
            <a href="../../index.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
        <!-- Панель действий -->
        <div class="action-panel">
            <h2 style="margin: 0 0 20px 0; color: #2c3e50;">Быстрые действия</h2>
            <div class="action-buttons">
                <a href="receive.php" class="btn btn-success">
                    <i class="fas fa-plus-circle"></i> Оприходование товара
                </a>
                <a href="delete.php" class="btn btn-danger">
                    <i class="fas fa-minus-circle"></i> Списание товара
                </a>
                <button class="btn btn-primary" onclick="window.print()">
                    <i class="fas fa-print"></i> Печать отчета
                </button>
                <button class="btn btn-warning" onclick="exportToExcel()">
                    <i class="fas fa-file-excel"></i> Экспорт в Excel
                </button>
            </div>
        </div>
        
        <!-- Статистика -->
        <div class="stats-cards">
            <div class="stat-card primary">
                <i class="fas fa-boxes fa-2x" style="color: #3498db;"></i>
                <div class="stat-value"><?php echo number_format($totalItems, 0, '.', ' '); ?></div>
                <div class="stat-label">Всего единиц товара</div>
            </div>
            
            <div class="stat-card success">
                <i class="fas fa-money-bill-wave fa-2x" style="color: #2ecc71;"></i>
                <div class="stat-value"><?php echo number_format($totalValue, 2, '.', ' '); ?> ₽</div>
                <div class="stat-label">Общая стоимость</div>
            </div>
            
            <div class="stat-card warning">
                <i class="fas fa-warehouse fa-2x" style="color: #f39c12;"></i>
                <div class="stat-value"><?php echo count($warehouses); ?></div>
                <div class="stat-label">Активных складов</div>
            </div>
            
            <div class="stat-card danger">
                <i class="fas fa-box-open fa-2x" style="color: #e74c3c;"></i>
                <div class="stat-value"><?php echo count($warehouseItems); ?></div>
                <div class="stat-label">Позиций номенклатуры</div>
            </div>
        </div>
        
        <!-- Фильтры -->
        <div class="filter-panel">
            <h3 style="margin: 0 0 15px 0; color: #2c3e50;"><i class="fas fa-filter"></i> Фильтры</h3>
            <form method="GET" class="filter-form">
                <div class="form-group">
                    <label><i class="fas fa-warehouse"></i> Склад:</label>
                    <select name="warehouse_id" class="form-control">
                        <option value="">Все склады</option>
                        <?php foreach ($allWarehouses as $wh): ?>
                        <option value="<?php echo $wh['id']; ?>" <?php echo $warehouseFilter == $wh['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($wh['name']); ?> (<?php echo htmlspecialchars($wh['division_name']); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-barcode"></i> Номенклатура:</label>
                    <select name="nomenclature_id" class="form-control">
                        <option value="">Вся номенклатура</option>
                        <?php foreach ($allNomenclatures as $nom): ?>
                        <option value="<?php echo $nom['id']; ?>" <?php echo $nomenclatureFilter == $nom['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($nom['name']); ?> (<?php echo htmlspecialchars($nom['barcode']); ?>)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-search"></i> Поиск:</label>
                    <input type="text" name="search" class="form-control" placeholder="Название, штрих-код, описание..." 
                           value="<?php echo htmlspecialchars($searchTerm); ?>">
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn btn-primary" style="height: 40px;">
                        <i class="fas fa-filter"></i> Применить фильтры
                    </button>
                    <a href="view.php" class="btn" style="height: 40px; background: #f8f9fa; color: #333; display: inline-flex; align-items: center; justify-content: center; width: 100%; margin-top: 8px;">
                        <i class="fas fa-times"></i> Сбросить
                    </a>
                </div>
            </form>
        </div>
        
        <!-- Карточки складов -->
        <?php if (count($warehouses) > 0): ?>
        <div style="margin-bottom: 30px;">
            <h2><i class="fas fa-warehouse"></i> Склады (<?php echo count($warehouses); ?>)</h2>
            <div class="warehouse-cards">
                <?php foreach ($warehouses as $warehouseId => $warehouse): ?>
                <div class="warehouse-card">
                    <h3>
                        <?php echo htmlspecialchars($warehouse['name']); ?>
                        <span style="font-size: 14px; color: #7f8c8d; display: block; margin-top: 5px;">
                            <?php echo htmlspecialchars($warehouse['division']); ?>
                        </span>
                    </h3>
                    
                    <div class="stats">
                        <div class="stat">
                            <div class="stat-value"><?php echo $warehouse['item_count']; ?></div>
                            <div class="stat-label">Позиций</div>
                        </div>
                        <div class="stat">
                            <div class="stat-value"><?php echo number_format($warehouse['total_quantity'], 0, '.', ' '); ?></div>
                            <div class="stat-label">Единиц</div>
                        </div>
                        <div class="stat">
                            <div class="stat-value"><?php echo number_format($warehouse['total_value'], 0, '.', ' '); ?> ₽</div>
                            <div class="stat-label">Стоимость</div>
                        </div>
                    </div>
                    
                    <div style="margin-top: 15px;">
                        <a href="?warehouse_id=<?php echo $warehouseId; ?>" class="btn btn-primary btn-sm" style="padding: 6px 12px; font-size: 12px;">
                            <i class="fas fa-eye"></i> Показать товары
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Таблица товаров -->
        <div>
            <h2 style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <span><i class="fas fa-boxes"></i> Товары на складах</span>
                <span style="font-size: 14px; color: #7f8c8d;">
                    <?php echo count($warehouseItems); ?> позиций
                </span>
            </h2>
            
            <?php if (count($warehouseItems) > 0): ?>
            <div style="overflow-x: auto;">
                <table class="warehouse-table">
                    <thead>
                        <tr>
                            <th width="250">Товар</th>
                            <th width="120">Штрих-код</th>
                            <th width="200">Склад</th>
                            <th width="100">Количество</th>
                            <th width="120">Ср. цена</th>
                            <th width="120">Стоимость</th>
                            <th width="120">Посл. поступление</th>
                            <th width="150">Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($warehouseItems as $item): 
                        $totalCost = $item['total_quantity'] * $item['avg_price'];
                        $lastReceived = $item['last_received'] ? date('d.m.Y', strtotime($item['last_received'])) : '—';
                        ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($item['nomenclature_name']); ?></strong>
                                <?php if ($item['description']): ?>
                                <div style="font-size: 12px; color: #7f8c8d; margin-top: 5px;">
                                    <?php echo htmlspecialchars(substr($item['description'], 0, 100)); ?>
                                    <?php if (strlen($item['description']) > 100): ?>...<?php endif; ?>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-info">
                                    <i class="fas fa-barcode"></i> <?php echo htmlspecialchars($item['barcode']); ?>
                                </span>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($item['warehouse_name']); ?>
                                <div style="font-size: 12px; color: #7f8c8d;">
                                    <?php echo htmlspecialchars($item['division_name']); ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?php echo $item['total_quantity'] > 10 ? 'badge-success' : 'badge-warning'; ?>">
                                    <?php echo number_format($item['total_quantity'], 0, '.', ' '); ?> шт.
                                </span>
                            </td>
                            <td>
                                <strong><?php echo number_format($item['avg_price'], 2, '.', ' '); ?> ₽</strong>
                            </td>
                            <td>
                                <strong style="color: #2ecc71;"><?php echo number_format($totalCost, 2, '.', ' '); ?> ₽</strong>
                            </td>
                            <td>
                                <?php echo $lastReceived; ?>
                            </td>
                            <td>
                                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                    <a href="receive.php?nomenclature_id=<?php echo $item['nomenclature_id']; ?>&warehouse_id=<?php echo $item['warehouse_id']; ?>" 
                                       class="btn btn-success btn-sm" style="padding: 4px 8px; font-size: 12px;" title="Оприходовать">
                                        <i class="fas fa-plus"></i>
                                    </a>
                                    <a href="delete.php?nomenclature_id=<?php echo $item['nomenclature_id']; ?>&warehouse_id=<?php echo $item['warehouse_id']; ?>" 
                                       class="btn btn-danger btn-sm" style="padding: 4px 8px; font-size: 12px;" title="Списать">
                                        <i class="fas fa-minus"></i>
                                    </a>
                                    <a href="../nomenclatures/edit.php?id=<?php echo $item['nomenclature_id']; ?>" 
                                       class="btn btn-primary btn-sm" style="padding: 4px 8px; font-size: 12px;" title="Редактировать">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr style="background: #f8f9fa; font-weight: bold;">
                            <td colspan="3" style="text-align: right;">Итого по фильтру:</td>
                            <td>
                                <?php 
                                $filteredTotalQty = array_sum(array_column($warehouseItems, 'total_quantity'));
                                echo number_format($filteredTotalQty, 0, '.', ' ');
                                ?> шт.
                            </td>
                            <td>—</td>
                            <td>
                                <?php 
                                $filteredTotalCost = 0;
                                foreach ($warehouseItems as $item) {
                                    $filteredTotalCost += $item['total_quantity'] * $item['avg_price'];
                                }
                                echo number_format($filteredTotalCost, 2, '.', ' ');
                                ?> ₽
                            </td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <?php else: ?>
            <div class="alert alert-warning">
                <i class="fas fa-box-open"></i> Товары не найдены.
                <?php if ($warehouseFilter || $nomenclatureFilter || $searchTerm): ?>
                <a href="view.php" style="color: #856404; text-decoration: underline; margin-left: 10px;">
                    Показать все товары
                </a>
                <?php endif; ?>
            </div>
            
            <div style="text-align: center; padding: 40px; color: #999;">
                <i class="fas fa-warehouse fa-4x" style="margin-bottom: 20px; color: #ddd;"></i>
                <h3>Нет товаров на складах</h3>
                <p>Начните с оприходования товаров</p>
                <a href="receive.php" class="btn btn-success" style="margin-top: 15px;">
                    <i class="fas fa-plus-circle"></i> Оприходовать первый товар
                </a>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Информационный блок -->
        <div class="alert alert-info" style="margin-top: 30px;">
            <i class="fas fa-info-circle"></i>
            <div>
                <strong>Управление складом:</strong>
                <ul style="margin: 10px 0 0 20px; padding: 0;">
                    <li><strong>Оприходование</strong> — добавление товара на склад при поступлении от поставщика</li>
                    <li><strong>Списание</strong> — удаление товара со склада при продаже, порче или ином выбытии</li>
                    <li><strong>Инвентаризация</strong> — сверка фактического наличия товара с учетными данными</li>
                </ul>
            </div>
        </div>
    </div>
    
    <script>
        // Экспорт в Excel
        function exportToExcel() {
            const table = document.querySelector('.warehouse-table');
            if (!table) return;
            
            let csv = [];
            // Заголовки
            const headers = [];
            table.querySelectorAll('th').forEach(th => {
                headers.push(th.textContent.trim());
            });
            csv.push(headers.join(','));
            
            // Данные
            table.querySelectorAll('tbody tr').forEach(row => {
                const rowData = [];
                row.querySelectorAll('td').forEach((td, index) => {
                    if (index !== 7) { // Пропускаем колонку действий
                        let text = td.textContent.trim();
                        // Убираем лишние пробелы и символы
                        text = text.replace(/\s+/g, ' ').replace(/[^\w\s.,₽-]/g, '');
                        rowData.push(`"${text}"`);
                    }
                });
                csv.push(rowData.join(','));
            });
            
            // Создаем и скачиваем файл
            const csvContent = "data:text/csv;charset=utf-8," + csv.join('\n');
            const encodedUri = encodeURI(csvContent);
            const link = document.createElement("a");
            link.setAttribute("href", encodedUri);
            link.setAttribute("download", `склад_${new Date().toISOString().slice(0,10)}.csv`);
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        }
        
        // Автоматическое обновление каждые 5 минут
        setInterval(() => {
            console.log('Автоматическое обновление данных склада...');
            // Можно добавить AJAX обновление данных
        }, 300000);
        
        // Подсветка строк при наведении
        document.addEventListener('DOMContentLoaded', function() {
            const rows = document.querySelectorAll('.warehouse-table tbody tr');
            rows.forEach(row => {
                row.addEventListener('mouseenter', function() {
                    this.style.backgroundColor = '#f0f7ff';
                });
                row.addEventListener('mouseleave', function() {
                    this.style.backgroundColor = '';
                });
            });
            
            // Быстрый поиск по таблице (дополнительно к фильтрам)
            const searchInput = document.querySelector('input[name="search"]');
            if (searchInput) {
                searchInput.addEventListener('input', function() {
                    const searchTerm = this.value.toLowerCase();
                    const rows = document.querySelectorAll('.warehouse-table tbody tr');
                    
                    rows.forEach(row => {
                        const rowText = row.textContent.toLowerCase();
                        row.style.display = rowText.includes(searchTerm) ? '' : 'none';
                    });
                });
            }
        });
        
        // Печать отчета
        function printReport() {
            const printContent = document.querySelector('.container').innerHTML;
            const originalContent = document.body.innerHTML;
            
            document.body.innerHTML = `
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Отчет по складу - ${new Date().toLocaleDateString()}</title>
                    <style>
                        body { font-family: Arial, sans-serif; margin: 20px; }
                        h1, h2, h3 { color: #333; }
                        table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                        th { background-color: #f2f2f2; }
                        .no-print { display: none; }
                        @media print {
                            .no-print { display: none; }
                            .print-only { display: block; }
                        }
                    </style>
                </head>
                <body>
                    <h1>Отчет по складу</h1>
                    <p>Дата формирования: ${new Date().toLocaleDateString()} ${new Date().toLocaleTimeString()}</p>
                    ${printContent}
                </body>
                </html>
            `;
            
            window.print();
            document.body.innerHTML = originalContent;
            window.location.reload();
        }
        
        // Заменяем стандартный window.print на нашу функцию
        window.print = printReport;
    </script>
</body>
</html>