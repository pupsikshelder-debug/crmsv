<?php
require_once '../../includes/auth_check.php';

// Проверяем выбрано ли подразделение
if (!isset($_SESSION['current_division_id'])) {
    header('Location: ../../select_division.php');
    exit();
}

// Получаем товары со склада текущего подразделения
$stmt = $pdo->prepare("
    SELECT 
        wi.id as warehouse_item_id,
        wi.quantity,
        wi.price,
        n.name,
        n.barcode,
        w.name as warehouse_name
    FROM warehouse_items wi
    JOIN nomenclatures n ON wi.nomenclature_id = n.id
    JOIN warehouses w ON wi.warehouse_id = w.id
    WHERE wi.warehouse_id = ?
    AND wi.quantity > 0
    ORDER BY n.name
");
$stmt->execute([$_SESSION['current_warehouse_id']]);
$products = $stmt->fetchAll();

// Получаем текущую открытую смену
$stmt = $pdo->prepare("
    SELECT * FROM shifts 
    WHERE division_id = ? 
    AND status = 'open'
    ORDER BY opened_at DESC 
    LIMIT 1
");
$stmt->execute([$_SESSION['current_division_id']]);
$current_shift = $stmt->fetch();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Новый чек - CRM KKM</title>
    <script>var KkmServerAddIn = {};</script>
    <style>
        :root {
            --primary: #3498db;
            --secondary: #2ecc71;
            --danger: #e74c3c;
            --warning: #f39c12;
            --light: #f8f9fa;
            --dark: #2c3e50;
            --gray: #95a5a6;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: #f5f7fa;
        }
        
        .header {
            background: white;
            padding: 15px 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        
        .header h1 {
            color: var(--dark);
            font-size: 24px;
        }
        
        .user-info {
            display: flex;
            gap: 20px;
            align-items: center;
        }
        
        .check-type-selector {
            display: flex;
            gap: 10px;
            margin: 20px 30px;
        }
        
        .check-type-btn {
            padding: 15px 30px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            flex: 1;
        }
        
        .check-type-btn.active {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .btn-sale {
            background: var(--secondary);
            color: white;
        }
        
        .btn-return {
            background: var(--warning);
            color: white;
        }
        
        .btn-correction {
            background: var(--gray);
            color: white;
        }
        
        .container {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 20px;
            padding: 0 30px 30px;
            min-height: calc(100vh - 150px);
        }
        
        .products-section {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
        }
        
        .check-section {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            display: flex;
            flex-direction: column;
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--light);
        }
        
        .section-header h2 {
            color: var(--dark);
            font-size: 20px;
        }
        
        .search-box {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid var(--light);
            border-radius: 8px;
            font-size: 16px;
            margin-bottom: 20px;
            transition: border-color 0.3s;
        }
        
        .search-box:focus {
            border-color: var(--primary);
            outline: none;
        }
        
        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            max-height: 60vh;
            overflow-y: auto;
            padding-right: 10px;
        }
        
        .product-card {
            background: var(--light);
            border-radius: 10px;
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
        }
        
        .product-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            border-color: var(--primary);
        }
        
        .product-card.selected {
            background: #d4edda;
            border-color: var(--secondary);
        }
        
        .product-name {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
            font-size: 14px;
        }
        
        .product-price {
            color: var(--primary);
            font-weight: bold;
            font-size: 18px;
            margin: 10px 0;
        }
        
        .product-stock {
            color: var(--gray);
            font-size: 12px;
        }
        
        .product-barcode {
            color: var(--gray);
            font-size: 11px;
            font-family: monospace;
        }
        
        .check-items {
            flex: 1;
            overflow-y: auto;
            margin: 20px 0;
            padding-right: 10px;
        }
        
        .check-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 15px;
            background: var(--light);
            border-radius: 8px;
            margin-bottom: 10px;
        }
        
        .item-info h4 {
            margin-bottom: 5px;
        }
        
        .item-controls {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 10px;
            background: white;
            border-radius: 20px;
            padding: 5px;
        }
        
        .qty-btn {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            border: none;
            background: var(--primary);
            color: white;
            font-weight: bold;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .qty-value {
            min-width: 30px;
            text-align: center;
            font-weight: bold;
        }
        
        .item-total {
            font-weight: bold;
            color: var(--dark);
            min-width: 80px;
            text-align: right;
        }
        
        .check-totals {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 2px solid var(--light);
        }
        
        .total-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            color: var(--dark);
        }
        
        .total-row.grand-total {
            font-size: 24px;
            font-weight: bold;
            color: var(--secondary);
            padding: 15px 0;
            border-top: 2px solid var(--light);
            margin-top: 10px;
        }
        
        .payment-section {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 2px solid var(--light);
        }
        
        .payment-method {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-bottom: 20px;
        }
        
        .payment-input {
            padding: 12px;
            border: 2px solid var(--light);
            border-radius: 8px;
            font-size: 16px;
            text-align: right;
        }
        
        .payment-input:focus {
            border-color: var(--primary);
            outline: none;
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        
        .btn {
            padding: 15px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: var(--secondary);
            color: white;
        }
        
        .btn-success:hover {
            background: #27ae60;
            transform: translateY(-2px);
        }
        
        .btn-danger {
            background: var(--danger);
            color: white;
        }
        
        .btn-danger:hover {
            background: #c0392b;
        }
        
        .btn:disabled {
            background: var(--gray);
            cursor: not-allowed;
            transform: none !important;
        }
        
        .shift-warning {
            background: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 2000;
            padding: 20px;
        }
        
        .modal-content {
            background: white;
            border-radius: 15px;
            padding: 30px;
            max-width: 500px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .connection-status {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 10px 20px;
            border-radius: 20px;
            font-weight: bold;
            z-index: 1001;
            box-shadow: 0 3px 10px rgba(0,0,0,0.2);
        }
        
        .connected {
            background: var(--secondary);
            color: white;
        }
        
        .disconnected {
            background: var(--danger);
            color: white;
        }
        
        @media (max-width: 1024px) {
            .container {
                grid-template-columns: 1fr;
            }
            
            .products-grid {
                max-height: 40vh;
            }
        }
        
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                gap: 10px;
                padding: 15px;
            }
            
            .container {
                padding: 15px;
            }
            
            .check-type-selector {
                margin: 15px;
            }
            
            .payment-method {
                grid-template-columns: 1fr;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="../../js/kkm_connection.js"></script>
</head>
<body>
    <!-- Статус соединения -->
<div id="connectionStatus" class="connection-status" 
     style="position: fixed; top: 10px; right: 1000px; padding: 10px 20px; 
            border-radius: 20px; font-weight: bold; z-index: 1001;">
    <i class="fas fa-sync fa-spin"></i> Проверка связи...
</div>
    
    <!-- Шапка -->
    <div class="header">
        <h1><i class="fas fa-receipt"></i> Новый чек</h1>
        <div class="user-info">
            <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($_SESSION['user_name']); ?></span>
            <span><i class="fas fa-store"></i> <?php echo htmlspecialchars($_SESSION['current_division_name']); ?></span>
            <a href="../../index.php" style="color: var(--primary); text-decoration: none;">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
    </div>
    
    <?php if (!$current_shift): ?>
    <div class="shift-warning" style="margin: 20px 30px;">
        <i class="fas fa-exclamation-triangle"></i>
        <div>
            <strong>Смена не открыта!</strong> Для работы с чеками необходимо открыть смену.
            <br>
            <a href="../shifts/" style="color: #856404; font-weight: bold;">Открыть смену</a>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Выбор типа чека -->
    <div>
<a href="new_check.php" class="btn btn-primary">
        <i class="fas fa-plus"></i> Новый чек
    </a>
    <a href="return.php" class="btn btn-danger">
        <i class="fas fa-undo"></i> Возврат чека
    </a>
    <a href="correction.php" class="btn btn-warning">
        <i class="fas fa-edit"></i> Коррекция чека
    </a>
    </div>
    
    <!-- Основной контент -->
    <div class="container">
        <!-- Левая колонка: Товары -->
        <div class="products-section">
            <div class="section-header">
                <h2><i class="fas fa-boxes"></i> Товары на складе</h2>
                <span id="productsCount"><?php echo count($products); ?> товаров</span>
            </div>
            
            <input type="text" 
                   id="productSearch" 
                   class="search-box" 
                   placeholder="Поиск по названию или штрих-коду...">
            
            <div class="products-grid" id="productsGrid">
                <?php foreach ($products as $product): ?>
                <div class="product-card" 
                     data-id="<?php echo $product['warehouse_item_id']; ?>"
                     data-name="<?php echo htmlspecialchars($product['name']); ?>"
                     data-price="<?php echo $product['price']; ?>"
                     data-barcode="<?php echo htmlspecialchars($product['barcode']); ?>"
                     data-stock="<?php echo $product['quantity']; ?>"
                     onclick="addToCheck(this)">
                    <div class="product-name"><?php echo htmlspecialchars($product['name']); ?></div>
                    <div class="product-barcode"><?php echo htmlspecialchars($product['barcode']); ?></div>
                    <div class="product-price"><?php echo number_format($product['price'], 2); ?> ₽</div>
                    <div class="product-stock">Остаток: <?php echo $product['quantity']; ?> шт.</div>
                </div>
                <?php endforeach; ?>
                
                <?php if (count($products) === 0): ?>
                <div style="grid-column: 1 / -1; text-align: center; padding: 40px; color: var(--gray);">
                    <i class="fas fa-box-open fa-3x" style="margin-bottom: 20px;"></i>
                    <h3>На складе нет товаров</h3>
                    <p>Добавьте товары через модуль оприходования</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Правая колонка: Чек -->
        <div class="check-section">
            <div class="section-header">
                <h2><i class="fas fa-receipt"></i> Текущий чек</h2>
                <span id="itemsCount">0 товаров</span>
            </div>
            
            <div class="check-items" id="checkItems">
                <!-- Товары будут добавляться сюда -->
                <div style="text-align: center; padding: 40px; color: var(--gray);">
                    <i class="fas fa-shopping-cart fa-3x" style="margin-bottom: 20px;"></i>
                    <p>Добавьте товары из левой колонки</p>
                </div>
            </div>
            
            <div class="check-totals">
                <div class="total-row">
                    <span>Количество товаров:</span>
                    <span id="totalQuantity">0</span>
                </div>
                <div class="total-row">
                    <span>Сумма:</span>
                    <span id="subtotal">0.00 ₽</span>
                </div>
                <div class="total-row grand-total">
                    <span>ИТОГО:</span>
                    <span id="grandTotal">0.00 ₽</span>
                </div>
            </div>
            
            <div class="payment-section">
                <h3 style="margin-bottom: 15px;"><i class="fas fa-money-bill-wave"></i> Оплата</h3>
                <div class="payment-method">
                    <div>
                        <label style="display: block; margin-bottom: 5px; color: var(--dark);">
                            <i class="fas fa-money-bill"></i> Наличные:
                        </label>
                        <input type="number" 
                               id="cashPayment" 
                               class="payment-input" 
                               value="0" 
                               min="0" 
                               step="0.01" 
                               onchange="updatePayments()">
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 5px; color: var(--dark);">
                            <i class="fas fa-credit-card"></i> Карта:
                        </label>
                        <input type="number" 
                               id="cardPayment" 
                               class="payment-input" 
                               value="0" 
                               min="0" 
                               step="0.01" 
                               onchange="updatePayments()">
                    </div>
                </div>
                
                <div class="total-row" style="margin-top: 10px;">
                    <span>Остаток к оплате:</span>
                    <span id="remainingAmount" style="color: var(--danger); font-weight: bold;">0.00 ₽</span>
                </div>
            </div>
            
            <div class="action-buttons">
                <button class="btn btn-danger" onclick="clearCheck()">
                    <i class="fas fa-trash"></i> Очистить
                </button>
                <button class="btn btn-success" id="printButton" onclick="printCheck()" disabled>
                    <i class="fas fa-print"></i> Печатать чек
                </button>
            </div>
        </div>
    </div>
    
    <!-- Модальное окно результата -->
    <div id="resultModal" class="modal-overlay">
        <div class="modal-content">
            <h2 style="margin-bottom: 20px; color: var(--dark);">
                <i class="fas fa-check-circle"></i> Чек успешно создан
            </h2>
            <div id="modalContent">
                <!-- Информация о чеке -->
            </div>
            <div style="display: flex; gap: 10px; margin-top: 30px;">
                <button class="btn btn-primary" onclick="closeModal()" style="flex: 1;">
                    <i class="fas fa-times"></i> Закрыть
                </button>
                <button class="btn btn-success" onclick="printAnother()" style="flex: 1;">
                    <i class="fas fa-receipt"></i> Новый чек
                </button>
            </div>
        </div>
    </div>
    
    <script>
        // Глобальные переменные
        let checkType = 'sale';
        let checkItems = {};
        let currentShiftId = <?php echo $current_shift ? $current_shift['id'] : 'null'; ?>;
        
        // Инициализация при загрузке
        document.addEventListener('DOMContentLoaded', function() {
            // Проверка связи с ККТ
            // Проверка связи с ККТ (использует общий класс)
function checkKKTConnection() {
    // Используем глобальный экземпляр
    window.kkmConnection.onConnectionChange((connected) => {
        if (connected) {
            console.log('ККТ подключена к странице new_check.php');
            enableCheckOperations();
        } else {
            console.log('ККТ не подключена к странице new_check.php');
            disableCheckOperations();
        }
    });
    
    // Первоначальная проверка
    window.kkmConnection.checkConnection();
}

// Включение операций с чеком
function enableCheckOperations() {
    const printBtn = document.getElementById('printButton');
    if (printBtn) {
        printBtn.disabled = false;
        printBtn.innerHTML = '<i class="fas fa-print"></i> Печатать чек';
    }
    
    // Делаем товары кликабельными
    document.querySelectorAll('.product-card').forEach(card => {
        card.style.opacity = '1';
        card.style.cursor = 'pointer';
        card.onclick = function() {
            addToCheck(this);
        };
    });
}

// Отключение операций с чеком
function disableCheckOperations() {
    const printBtn = document.getElementById('printButton');
    if (printBtn) {
        printBtn.disabled = true;
        printBtn.innerHTML = '<i class="fas fa-ban"></i> Нет связи с ККТ';
    }
    
    // Делаем товары не кликабельными
    document.querySelectorAll('.product-card').forEach(card => {
        card.style.opacity = '0.5';
        card.style.cursor = 'not-allowed';
        card.onclick = null;
    });
}

// Обновите функцию печати чека:
async function printCheck() {
    if (!currentShiftId) {
        alert('Сначала откройте смену!');
        return;
    }
    
    if (!window.kkmConnection.isConnected) {
        alert('Нет соединения с ККТ! Проверьте подключение расширения.');
        return;
    }
    
    // ... остальной код функции ...
    
    try {
        // Используем общий класс для печати
        const kkmResult = await window.kkmConnection.printCheck(kkmData);
        
        // ... обработка результата ...
    } catch (error) {
        console.error('Ошибка печати:', error);
        alert('Ошибка печати чека: ' + error.message);
    }
}
            
            // Настройка поиска
            document.getElementById('productSearch').addEventListener('input', function() {
                filterProducts(this.value);
            });
            
            // Автоматически распределяем оплату
            document.getElementById('cashPayment').addEventListener('change', function() {
                distributePayment();
            });
            
            document.getElementById('cardPayment').addEventListener('change', function() {
                distributePayment();
            });
            
            // Проверяем есть ли открытая смена
            if (!currentShiftId) {
                disableCheckOperations();
            }
        });
        
        // Проверка связи с ККТ
        function checkKKTConnection() {
            const statusElement = document.getElementById('connectionStatus');
            
            try {
                if (typeof KkmServer !== 'undefined') {
                    statusElement.innerHTML = '<i class="fas fa-wifi"></i> Соединение установлено';
                    statusElement.className = 'connection-status connected';
                    statusElement.style.display = 'block';
                } else {
                    statusElement.innerHTML = '<i class="fas fa-wifi-slash"></i> Нет соединения с ККТ';
                    statusElement.className = 'connection-status disconnected';
                    statusElement.style.display = 'block';
                }
            } catch (error) {
                statusElement.innerHTML = '<i class="fas fa-exclamation-triangle"></i> Ошибка проверки связи';
                statusElement.className = 'connection-status disconnected';
                statusElement.style.display = 'block';
            }
        }
        
        // Установка типа чека
        function setCheckType(type) {
            checkType = type;
            
            // Обновляем кнопки
            document.querySelectorAll('.check-type-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Обновляем текст кнопки печати
            const printBtn = document.getElementById('printButton');
            if (type === 'sale') {
                printBtn.innerHTML = '<i class="fas fa-print"></i> Печатать чек';
            } else if (type === 'return') {
                printBtn.innerHTML = '<i class="fas fa-undo"></i> Печатать возврат';
            } else {
                printBtn.innerHTML = '<i class="fas fa-edit"></i> Печатать коррекцию';
            }
        }
        
        // Фильтрация товаров
        function filterProducts(searchText) {
            const products = document.querySelectorAll('.product-card');
            let visibleCount = 0;
            
            products.forEach(product => {
                const name = product.dataset.name.toLowerCase();
                const barcode = product.dataset.barcode.toLowerCase();
                const search = searchText.toLowerCase();
                
                if (name.includes(search) || barcode.includes(search)) {
                    product.style.display = 'block';
                    visibleCount++;
                } else {
                    product.style.display = 'none';
                }
            });
            
            document.getElementById('productsCount').textContent = visibleCount + ' товаров';
        }
        
        // Добавление товара в чек
        function addToCheck(productElement) {
            const id = productElement.dataset.id;
            const name = productElement.dataset.name;
            const price = parseFloat(productElement.dataset.price);
            const barcode = productElement.dataset.barcode;
            const stock = parseInt(productElement.dataset.stock);
            
            if (checkItems[id]) {
                // Увеличиваем количество, если есть остаток
                if (checkItems[id].quantity < stock) {
                    checkItems[id].quantity++;
                } else {
                    alert('Недостаточно товара на складе!');
                    return;
                }
            } else {
                // Добавляем новый товар
                checkItems[id] = {
                    id: id,
                    name: name,
                    price: price,
                    barcode: barcode,
                    quantity: 1,
                    stock: stock
                };
            }
            
            // Помечаем товар как выбранный
            productElement.classList.add('selected');
            
            updateCheckDisplay();
        }
        
        // Обновление отображения чека
        function updateCheckDisplay() {
            const checkItemsElement = document.getElementById('checkItems');
            let totalQuantity = 0;
            let subtotal = 0;
            let html = '';
            
            for (const id in checkItems) {
                const item = checkItems[id];
                const itemTotal = item.price * item.quantity;
                
                totalQuantity += item.quantity;
                subtotal += itemTotal;
                
                html += `
                    <div class="check-item" data-id="${id}">
                        <div class="item-info">
                            <h4>${item.name}</h4>
                            <small>${item.barcode} | ${item.price.toFixed(2)} ₽</small>
                        </div>
                        <div class="item-controls">
                            <div class="quantity-control">
                                <button class="qty-btn" onclick="changeQuantity('${id}', -1)">-</button>
                                <span class="qty-value">${item.quantity}</span>
                                <button class="qty-btn" onclick="changeQuantity('${id}', 1)">+</button>
                            </div>
                            <div class="item-total">${itemTotal.toFixed(2)} ₽</div>
                            <button onclick="removeItem('${id}')" style="background: none; border: none; color: var(--danger); cursor: pointer;">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                `;
            }
            
            if (html === '') {
                html = `
                    <div style="text-align: center; padding: 40px; color: var(--gray);">
                        <i class="fas fa-shopping-cart fa-3x" style="margin-bottom: 20px;"></i>
                        <p>Добавьте товары из левой колонки</p>
                    </div>
                `;
            }
            
            checkItemsElement.innerHTML = html;
            
            // Обновляем статистику
            document.getElementById('itemsCount').textContent = Object.keys(checkItems).length + ' товаров';
            document.getElementById('totalQuantity').textContent = totalQuantity;
            document.getElementById('subtotal').textContent = subtotal.toFixed(2) + ' ₽';
            document.getElementById('grandTotal').textContent = subtotal.toFixed(2) + ' ₽';
            
            // Активируем кнопку печати если есть товары
            document.getElementById('printButton').disabled = Object.keys(checkItems).length === 0;
            
            // Обновляем поля оплаты
            updatePayments();
        }
        
        // Изменение количества товара
        function changeQuantity(itemId, delta) {
            const item = checkItems[itemId];
            const newQuantity = item.quantity + delta;
            
            if (newQuantity < 1) {
                removeItem(itemId);
                return;
            }
            
            if (newQuantity > item.stock) {
                alert('Недостаточно товара на складе!');
                return;
            }
            
            item.quantity = newQuantity;
            updateCheckDisplay();
        }
        
        // Удаление товара из чека
        function removeItem(itemId) {
            delete checkItems[itemId];
            
            // Снимаем выделение с товара в списке
            const productElement = document.querySelector(`.product-card[data-id="${itemId}"]`);
            if (productElement) {
                productElement.classList.remove('selected');
            }
            
            updateCheckDisplay();
        }
        
        // Обновление полей оплаты
        function updatePayments() {
            const total = parseFloat(document.getElementById('grandTotal').textContent) || 0;
            const cash = parseFloat(document.getElementById('cashPayment').value) || 0;
            const card = parseFloat(document.getElementById('cardPayment').value) || 0;
            const paid = cash + card;
            const remaining = total - paid;
            
            document.getElementById('remainingAmount').textContent = remaining.toFixed(2) + ' ₽';
            
            if (remaining <= 0) {
                document.getElementById('remainingAmount').style.color = 'var(--secondary)';
                document.getElementById('printButton').disabled = false;
            } else {
                document.getElementById('remainingAmount').style.color = 'var(--danger)';
                document.getElementById('printButton').disabled = true;
            }
        }
        
        // Автоматическое распределение оплаты
        function distributePayment() {
            const total = parseFloat(document.getElementById('grandTotal').textContent) || 0;
            const cashInput = document.getElementById('cashPayment');
            const cardInput = document.getElementById('cardPayment');
            
            const cash = parseFloat(cashInput.value) || 0;
            const card = parseFloat(cardInput.value) || 0;
            const paid = cash + card;
            
            if (paid > total) {
                // Переплата - распределяем обратно пропорционально
                const excess = paid - total;
                if (cash > 0 && card > 0) {
                    const cashRatio = cash / paid;
                    cashInput.value = (cash - excess * cashRatio).toFixed(2);
                    cardInput.value = (card - excess * (1 - cashRatio)).toFixed(2);
                } else if (cash > 0) {
                    cashInput.value = (cash - excess).toFixed(2);
                } else if (card > 0) {
                    cardInput.value = (card - excess).toFixed(2);
                }
            }
            
            updatePayments();
        }
        
        // Очистка чека
        function clearCheck() {
            if (confirm('Очистить весь чек?')) {
                checkItems = {};
                
                // Снимаем выделение со всех товаров
                document.querySelectorAll('.product-card').forEach(card => {
                    card.classList.remove('selected');
                });
                
                updateCheckDisplay();
                
                // Сбрасываем оплату
                document.getElementById('cashPayment').value = '0';
                document.getElementById('cardPayment').value = '0';
                updatePayments();
            }
        }
        
        // Отключение операций с чеком (если смена не открыта)
        function disableCheckOperations() {
            document.getElementById('printButton').disabled = true;
            document.getElementById('printButton').innerHTML = '<i class="fas fa-ban"></i> Смена не открыта';
            
            // Делаем товары не кликабельными
            document.querySelectorAll('.product-card').forEach(card => {
                card.style.opacity = '0.5';
                card.style.cursor = 'not-allowed';
                card.onclick = null;
            });
        }
        
        // Печать чека
        async function printCheck() {
            if (!currentShiftId) {
                alert('Сначала откройте смену!');
                return;
            }
            
            const total = parseFloat(document.getElementById('grandTotal').textContent) || 0;
            const cash = parseFloat(document.getElementById('cashPayment').value) || 0;
            const card = parseFloat(document.getElementById('cardPayment').value) || 0;
            
            if (cash + card < total) {
                alert('Сумма оплаты меньше итоговой суммы!');
                return;
            }
            
            // Подготавливаем данные для отправки
            const checkData = {
                shift_id: currentShiftId,
                type: checkType,
                items: Object.values(checkItems).map(item => ({
                    warehouse_item_id: item.id,
                    name: item.name,
                    price: item.price,
                    quantity: item.quantity,
                    total: item.price * item.quantity
                })),
                total_amount: total,
                cash_amount: cash,
                card_amount: card,
                cashier_name: '<?php echo $_SESSION['user_name']; ?>'
            };
            
            // Показываем индикатор загрузки
            const printBtn = document.getElementById('printButton');
            const originalText = printBtn.innerHTML;
            printBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Печать...';
            printBtn.disabled = true;
            
            try {
                // 1. Сохраняем в базу данных
                const dbResponse = await fetch('../../api/save_check.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(checkData)
                });
                
                const dbResult = await dbResponse.json();
                
                if (!dbResult.success) {
                    throw new Error('Ошибка сохранения: ' + dbResult.error);
                }
                
                // 2. Отправляем на печать через ККТ
                if (typeof KkmServer !== 'undefined') {
                    await printToKKM(checkData);
                } else {
                    // Fallback - просто сохраняем в БД без печати
                    showSuccessModal(dbResult.check_id, false);
                }
                
            } catch (error) {
                alert('Ошибка: ' + error.message);
                printBtn.innerHTML = originalText;
                printBtn.disabled = false;
            }
        }
        
        // Печать через ККТ
        function printToKKM(checkData) {
            return new Promise((resolve, reject) => {
                // Подготавливаем данные для ККТ
                const kkmData = {
                    Command: "RegisterCheck",
                    TypeCheck: checkData.type === 'sale' ? 0 : 
                              checkData.type === 'return' ? 1 : 2,
                    CashierName: checkData.cashier_name,
                    IsFiscalCheck: true,
                    NotPrint: false,
                    CheckStrings: checkData.items.map(item => ({
                        Register: {
                            Name: item.name.substring(0, 64), // Ограничение ККТ
                            Quantity: item.quantity,
                            Price: item.price,
                            Amount: item.total,
                            Tax: 20, // По умолчанию 20% НДС
                            SignMethodCalculation: 4, // Полный расчет
                            SignCalculationObject: 1 // Товар
                        }
                    })),
                    Cash: checkData.cash_amount,
                    ElectronicPayment: checkData.card_amount,
                    IdCommand: generateGuid()
                };
                
                KkmServer.Execute(function(result) {
                    if (result.Status === 0) {
                        // Успешная печать
                        showSuccessModal(result.CheckNumber, true, result.QRCode);
                        resolve(result);
                    } else {
                        reject(new Error(result.Error || 'Ошибка печати чека'));
                    }
                }, kkmData);
            });
        }
        
        // Показать окно успешного создания чека
        function showSuccessModal(checkNumber, printed, qrCode = null) {
            const modal = document.getElementById('resultModal');
            const content = document.getElementById('modalContent');
            
            let html = `
                <div style="text-align: center; padding: 20px 0;">
                    <i class="fas fa-check-circle" style="font-size: 60px; color: var(--secondary); margin-bottom: 20px;"></i>
                    <h3 style="color: var(--secondary); margin-bottom: 10px;">Чек успешно создан</h3>
                    <p><strong>Номер чека:</strong> ${checkNumber}</p>
                    <p><strong>Тип:</strong> ${checkType === 'sale' ? 'Продажа' : checkType === 'return' ? 'Возврат' : 'Коррекция'}</p>
            `;
            
            if (printed) {
                html += `
                    <p style="color: var(--secondary); margin-top: 15px;">
                        <i class="fas fa-print"></i> Чек распечатан на ККТ
                    </p>
                `;
                
                if (qrCode) {
                    html += `
                        <div style="margin-top: 20px;">
                            <p><strong>QR-код для проверки:</strong></p>
                            <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; font-family: monospace; word-break: break-all;">
                                ${qrCode}
                            </div>
                        </div>
                    `;
                }
            } else {
                html += `
                    <p style="color: var(--warning); margin-top: 15px;">
                        <i class="fas fa-exclamation-triangle"></i> Чек сохранен, но не распечатан
                        <br><small>(Нет соединения с ККТ)</small>
                    </p>
                `;
            }
            
            html += `</div>`;
            content.innerHTML = html;
            modal.style.display = 'flex';
            
            // Очищаем чек после успешной печати
            setTimeout(() => {
                clearCheck();
            }, 100);
        }
        
        // Закрыть модальное окно
        function closeModal() {
            document.getElementById('resultModal').style.display = 'none';
        }
        
        // Печатать новый чек
        function printAnother() {
            closeModal();
            clearCheck();
        }
        
        // Генерация GUID для ККТ
        function generateGuid() {
            return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
                const r = Math.random() * 16 | 0;
                const v = c === 'x' ? r : (r & 0x3 | 0x8);
                return v.toString(16);
            });
        }
    </script>
</body>
</html>