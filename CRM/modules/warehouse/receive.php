<?php
require_once '../../includes/auth_check.php';

// Проверяем выбрано ли подразделение
if (!isset($_SESSION['current_division_id'])) {
    header('Location: ../../select_division.php');
    exit();
}

// Получаем список складов текущего подразделения
$stmt = $pdo->prepare("
    SELECT * FROM warehouses 
    WHERE division_id = ?
    ORDER BY name
");
$stmt->execute([$_SESSION['current_division_id']]);
$warehouses = $stmt->fetchAll();

// Если складов нет, создаем основной
if (count($warehouses) === 0) {
    $stmt = $pdo->prepare("
        INSERT INTO warehouses (division_id, name) 
        VALUES (?, 'Основной склад')
    ");
    $stmt->execute([$_SESSION['current_division_id']]);
    $warehouse_id = $pdo->lastInsertId();
    
    $warehouses = [[
        'id' => $warehouse_id,
        'name' => 'Основной склад'
    ]];
    
    $_SESSION['current_warehouse_id'] = $warehouse_id;
}

// Если не выбран склад - выбираем первый
if (!isset($_SESSION['current_warehouse_id']) && count($warehouses) > 0) {
    $_SESSION['current_warehouse_id'] = $warehouses[0]['id'];
}

// Получаем номенклатуры для автодополнения
$stmt = $pdo->prepare("SELECT * FROM nomenclatures ORDER BY name");
$stmt->execute();
$nomenclatures = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оприходование товара - Связь 22 CRM</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: #f5f7fa;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .header {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            color: #2c3e50;
            font-size: 24px;
        }
        
        .back-btn {
            background: #3498db;
            color: white;
            padding: 10px 20px;
            border-radius: 5px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .warehouse-selector {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .warehouse-selector label {
            font-weight: 600;
            color: #495057;
        }
        
        .warehouse-selector select {
            padding: 10px 15px;
            border: 1px solid #ced4da;
            border-radius: 5px;
            font-size: 16px;
            min-width: 300px;
        }
        
        .scanner-section {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            text-align: center;
        }
        
        .scanner-input {
            width: 100%;
            max-width: 500px;
            padding: 15px;
            font-size: 18px;
            border: 2px solid #3498db;
            border-radius: 8px;
            margin: 20px auto;
            text-align: center;
        }
        
        .scanner-input:focus {
            outline: none;
            border-color: #2980b9;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.2);
        }
        
        .scanner-help {
            color: #6c757d;
            font-size: 14px;
            margin-top: 10px;
        }
        
        .products-table {
            background: white;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .table-header {
            display: grid;
            grid-template-columns: 3fr 1fr 1fr 1fr 1fr 50px;
            background: #f8f9fa;
            padding: 15px;
            border-bottom: 2px solid #dee2e6;
            font-weight: 600;
            color: #495057;
        }
        
        .table-row {
            display: grid;
            grid-template-columns: 3fr 1fr 1fr 1fr 1fr 50px;
            padding: 15px;
            border-bottom: 1px solid #dee2e6;
            align-items: center;
        }
        
        .table-row:hover {
            background: #f8f9fa;
        }
        
        .no-products {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .qty-btn {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            border: 1px solid #ced4da;
            background: white;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .qty-value {
            min-width: 40px;
            text-align: center;
        }
        
        .price-input {
            width: 100%;
            padding: 8px;
            border: 1px solid #ced4da;
            border-radius: 5px;
            text-align: right;
        }
        
        .remove-btn {
            background: none;
            border: none;
            color: #dc3545;
            cursor: pointer;
            font-size: 18px;
        }
        
        .totals-section {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-top: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .total-items {
            font-size: 16px;
            color: #495057;
        }
        
        .total-amount {
            font-size: 24px;
            font-weight: bold;
            color: #28a745;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 20px;
        }
        
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 10px;
        }
        
        .btn-primary {
            background: #3498db;
            color: white;
        }
        
        .btn-primary:hover {
            background: #2980b9;
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: #28a745;
            color: white;
        }
        
        .btn-success:hover {
            background: #218838;
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #5a6268;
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
            z-index: 1000;
            padding: 20px;
        }
        
        .modal-content {
            background: white;
            border-radius: 10px;
            padding: 30px;
            max-width: 500px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #495057;
            font-weight: 500;
        }
        
        .form-group input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 5px;
            font-size: 16px;
        }
        
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
        }
        
        .alert-error {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }
        
        .alert-success {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 15px;
            }
            
            .header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
            
            .warehouse-selector {
                flex-direction: column;
                align-items: stretch;
            }
            
            .warehouse-selector select {
                min-width: unset;
                width: 100%;
            }
            
            .table-header,
            .table-row {
                grid-template-columns: 2fr 1fr 1fr 1fr;
                font-size: 14px;
            }
            
            .table-header div:nth-child(5),
            .table-row div:nth-child(5),
            .table-header div:nth-child(6),
            .table-row div:nth-child(6) {
                display: none;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <!-- Шапка -->
        <div class="header">
            <h1><i class="fas fa-boxes"></i> Оприходование товара</h1>
            <a href="./view.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
        <!-- Выбор склада -->
        <div class="warehouse-selector">
            <label for="warehouseSelect"><i class="fas fa-warehouse"></i> Склад:</label>
            <select id="warehouseSelect" onchange="changeWarehouse(this.value)">
                <?php foreach ($warehouses as $warehouse): ?>
                <option value="<?php echo $warehouse['id']; ?>" 
                        <?php echo ($_SESSION['current_warehouse_id'] ?? '') == $warehouse['id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($warehouse['name']); ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        
        <!-- Сканер штрих-кодов -->
        <div class="scanner-section">
            <h2><i class="fas fa-barcode"></i> Сканирование товаров</h2>
            <p class="scanner-help">Наведите сканер на штрих-код или введите вручную</p>
            
            <input type="text" 
                   id="barcodeInput" 
                   class="scanner-input" 
                   placeholder="Отсканируйте штрих-код..."
                   autofocus>
            
            <p class="scanner-help">
                <i class="fas fa-info-circle"></i> Нажмите Enter после сканирования каждого товара
            </p>
        </div>
        
        <!-- Сообщения -->
        <div id="errorAlert" class="alert alert-error"></div>
        <div id="successAlert" class="alert alert-success"></div>
        
        <!-- Таблица товаров -->
        <div class="products-table">
            <div class="table-header">
                <div>Наименование товара</div>
                <div>Штрих-код</div>
                <div>Количество</div>
                <div>Цена за шт.</div>
                <div>Сумма</div>
                <div></div>
            </div>
            
            <div id="productsContainer">
                <!-- Товары будут добавляться здесь -->
                <div class="no-products" id="noProductsMessage">
                    <i class="fas fa-box-open fa-3x" style="margin-bottom: 20px;"></i>
                    <h3>Товары не добавлены</h3>
                    <p>Отсканируйте первый товар, чтобы добавить его в список</p>
                </div>
            </div>
        </div>
        
        <!-- Итоги -->
        <div class="totals-section">
            <div class="total-items">
                <span id="totalItemsCount">0</span> товаров на сумму:
            </div>
            <div class="total-amount">
                <span id="totalAmount">0.00</span> ₽
            </div>
        </div>
        
        <!-- Кнопки действий -->
        <div class="action-buttons">
            <button class="btn btn-secondary" onclick="clearAll()">
                <i class="fas fa-trash"></i> Очистить все
            </button>
            <button class="btn btn-success" onclick="saveReceipt()">
                <i class="fas fa-save"></i> Сохранить оприходование
            </button>
        </div>
    </div>
    
    <!-- Модальное окно создания номенклатуры -->
    <div id="createNomenclatureModal" class="modal-overlay">
        <div class="modal-content">
            <h2 style="margin-bottom: 20px; color: #2c3e50;">
                <i class="fas fa-plus-circle"></i> Создать номенклатуру
            </h2>
            
            <div class="form-group">
                <label>Штрих-код *</label>
                <input type="text" id="newBarcode" readonly>
            </div>
            
            <div class="form-group">
                <label>Наименование товара *</label>
                <input type="text" id="newProductName" placeholder="Введите название товара">
            </div>
            
            <div class="form-group">
                <label>Описание (необязательно)</label>
                <input type="text" id="newProductDescription" placeholder="Описание товара">
            </div>
            
            <div class="action-buttons" style="margin-top: 30px;">
                <button class="btn btn-secondary" onclick="closeCreateModal()">
                    Отмена
                </button>
                <button class="btn btn-success" onclick="createNomenclature()">
                    <i class="fas fa-save"></i> Создать и добавить
                </button>
            </div>
        </div>
    </div>
    
    <script>
        // Глобальные переменные
        let products = {};
        let currentBarcode = '';
        let nomenclatureCache = <?php echo json_encode($nomenclatures); ?>;
        
        // Инициализация
        document.addEventListener('DOMContentLoaded', function() {
            // Фокус на поле сканирования
            document.getElementById('barcodeInput').focus();
            
            // Обработка сканера (Enter)
            document.getElementById('barcodeInput').addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const barcode = this.value.trim();
                    
                    if (barcode) {
                        processBarcode(barcode);
                        this.value = '';
                    }
                }
            });
            
            // Автодополнение при вводе вручную
            let debounceTimer;
            document.getElementById('barcodeInput').addEventListener('input', function() {
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    const value = this.value.trim();
                    if (value.length >= 3) {
                        searchNomenclature(value);
                    }
                }, 500);
            });
        });
        
        // Смена склада
        function changeWarehouse(warehouseId) {
            fetch('../../api/change_warehouse.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ warehouse_id: warehouseId })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Перезагружаем страницу
                    location.reload();
                }
            });
        }
        
        // Обработка штрих-кода
        async function processBarcode(barcode) {
            currentBarcode = barcode;
            
            // Ищем в кэше
            const nomenclature = nomenclatureCache.find(n => n.barcode === barcode);
            
            if (nomenclature) {
                // Товар найден - добавляем в список
                addProductToList(nomenclature);
            } else {
                // Товар не найден - показываем диалог создания
                showCreateNomenclatureModal(barcode);
            }
        }
        
        // Поиск номенклатуры по названию
        function searchNomenclature(searchText) {
            const results = nomenclatureCache.filter(n => 
                n.name.toLowerCase().includes(searchText.toLowerCase()) ||
                n.barcode.includes(searchText)
            );
            
            if (results.length > 0) {
                // Показываем подсказки
                console.log('Найдено:', results);
                // TODO: Реализовать dropdown с подсказками
            }
        }
        
        // Добавление товара в список
        function addProductToList(nomenclature) {
            const productId = nomenclature.id;
            
            if (products[productId]) {
                // Увеличиваем количество
                products[productId].quantity++;
            } else {
                // Добавляем новый товар
                products[productId] = {
                    id: productId,
                    name: nomenclature.name,
                    barcode: nomenclature.barcode,
                    quantity: 1,
                    price: 0,
                    total: 0
                };
            }
            
            updateProductsDisplay();
        }
        
        // Обновление отображения товаров
        function updateProductsDisplay() {
            const container = document.getElementById('productsContainer');
            const noProductsMessage = document.getElementById('noProductsMessage');
            
            if (Object.keys(products).length === 0) {
                noProductsMessage.style.display = 'block';
                container.innerHTML = '';
                container.appendChild(noProductsMessage);
            } else {
                noProductsMessage.style.display = 'none';
                
                let html = '';
                let totalItems = 0;
                let totalAmount = 0;
                
                for (const productId in products) {
                    const product = products[productId];
                    const productTotal = product.price * product.quantity;
                    
                    totalItems += product.quantity;
                    totalAmount += productTotal;
                    
                    html += `
                        <div class="table-row" data-id="${productId}">
                            <div>
                                <strong>${product.name}</strong>
                                <div style="font-size: 12px; color: #6c757d;">${product.barcode}</div>
                            </div>
                            <div>${product.barcode}</div>
                            <div>
                                <div class="quantity-control">
                                    <button class="qty-btn" onclick="changeQuantity('${productId}', -1)">-</button>
                                    <span class="qty-value">${product.quantity}</span>
                                    <button class="qty-btn" onclick="changeQuantity('${productId}', 1)">+</button>
                                </div>
                            </div>
                            <div>
                                <input type="number" 
                                       class="price-input" 
                                       value="${product.price}" 
                                       step="0.01" 
                                       min="0"
                                       onchange="updatePrice('${productId}', this.value)">
                            </div>
                            <div>${productTotal.toFixed(2)} ₽</div>
                            <div>
                                <button class="remove-btn" onclick="removeProduct('${productId}')">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                    `;
                }
                
                container.innerHTML = html;
                
                // Обновляем итоги
                document.getElementById('totalItemsCount').textContent = totalItems;
                document.getElementById('totalAmount').textContent = totalAmount.toFixed(2);
            }
        }
        
        // Изменение количества
        function changeQuantity(productId, delta) {
            const newQuantity = products[productId].quantity + delta;
            
            if (newQuantity < 1) {
                removeProduct(productId);
            } else {
                products[productId].quantity = newQuantity;
                updateProductsDisplay();
            }
        }
        
        // Обновление цены
        function updatePrice(productId, price) {
            products[productId].price = parseFloat(price) || 0;
            updateProductsDisplay();
        }
        
        // Удаление товара
        function removeProduct(productId) {
            if (confirm('Удалить товар из списка?')) {
                delete products[productId];
                updateProductsDisplay();
            }
        }
        
        // Очистка всего списка
        function clearAll() {
            if (Object.keys(products).length === 0) {
                return;
            }
            
            if (confirm('Очистить весь список товаров?')) {
                products = {};
                updateProductsDisplay();
            }
        }
        
        // Показать модальное окно создания номенклатуры
        function showCreateNomenclatureModal(barcode) {
            document.getElementById('newBarcode').value = barcode;
            document.getElementById('newProductName').value = '';
            document.getElementById('newProductDescription').value = '';
            document.getElementById('createNomenclatureModal').style.display = 'flex';
            document.getElementById('newProductName').focus();
        }
        
        // Закрыть модальное окно
        function closeCreateModal() {
            document.getElementById('createNomenclatureModal').style.display = 'none';
        }
        
        // Создание номенклатуры
        async function createNomenclature() {
            const barcode = document.getElementById('newBarcode').value;
            const name = document.getElementById('newProductName').value;
            const description = document.getElementById('newProductDescription').value;
            
            if (!name.trim()) {
                alert('Введите название товара');
                return;
            }
            
            try {
                const response = await fetch('../../api/create_nomenclature.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        barcode: barcode,
                        name: name,
                        description: description
                    })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    // Добавляем в кэш
                    nomenclatureCache.push({
                        id: result.nomenclature_id,
                        barcode: barcode,
                        name: name,
                        description: description
                    });
                    
                    // Добавляем товар в список
                    addProductToList({
                        id: result.nomenclature_id,
                        barcode: barcode,
                        name: name
                    });
                    
                    closeCreateModal();
                    showSuccess('Номенклатура создана');
                } else {
                    showError(result.error || 'Ошибка создания номенклатуры');
                }
            } catch (error) {
                showError('Ошибка сети: ' + error.message);
            }
        }
        
        // Сохранение оприходования
        async function saveReceipt() {
            if (Object.keys(products).length === 0) {
                showError('Добавьте хотя бы один товар');
                return;
            }
            
            // Проверяем, что у всех товаров указана цена
            for (const productId in products) {
                if (products[productId].price <= 0) {
                    showError('Укажите цену для всех товаров');
                    return;
                }
            }
            
            const warehouseId = document.getElementById('warehouseSelect').value;
            const receiptData = {
                warehouse_id: warehouseId,
                products: Object.values(products).map(p => ({
                    nomenclature_id: p.id,
                    quantity: p.quantity,
                    price: p.price
                }))
            };
            
            try {
                const response = await fetch('../../api/receive_goods.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(receiptData)
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showSuccess('Товар успешно оприходован!');
                    
                    // Очищаем список
                    products = {};
                    updateProductsDisplay();
                    
                    // Фокус на поле сканирования
                    document.getElementById('barcodeInput').focus();
                } else {
                    showError(result.error || 'Ошибка сохранения');
                }
            } catch (error) {
                showError('Ошибка сети: ' + error.message);
            }
        }
        
        // Показать сообщение об ошибке
        function showError(message) {
            const alert = document.getElementById('errorAlert');
            alert.innerHTML = `<i class="fas fa-exclamation-circle"></i> ${message}`;
            alert.style.display = 'block';
            
            setTimeout(() => {
                alert.style.display = 'none';
            }, 5000);
        }
        
        // Показать сообщение об успехе
        function showSuccess(message) {
            const alert = document.getElementById('successAlert');
            alert.innerHTML = `<i class="fas fa-check-circle"></i> ${message}`;
            alert.style.display = 'block';
            
            setTimeout(() => {
                alert.style.display = 'none';
            }, 5000);
        }
    </script>
</body>
</html>