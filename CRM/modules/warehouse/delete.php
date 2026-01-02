<?php
require_once '../../includes/auth_check.php';

if (!isset($_SESSION['current_division_id'])) {
    header('Location: ../../select_division.php');
    exit();
}

// Получаем склады текущего подразделения
$stmt = $pdo->prepare("
    SELECT * FROM warehouses 
    WHERE division_id = ?
    ORDER BY name
");
$stmt->execute([$_SESSION['current_division_id']]);
$warehouses = $stmt->fetchAll();

// Выбранный склад
$selected_warehouse_id = $_GET['warehouse_id'] ?? ($_SESSION['current_warehouse_id'] ?? ($warehouses[0]['id'] ?? null));

// Получаем товары на выбранном складе
$items = [];
if ($selected_warehouse_id) {
    $stmt = $pdo->prepare("
        SELECT 
            wi.*,
            n.name,
            n.barcode,
            wi.quantity as current_quantity
        FROM warehouse_items wi
        JOIN nomenclatures n ON wi.nomenclature_id = n.id
        WHERE wi.warehouse_id = ?
        AND wi.quantity > 0
        ORDER BY n.name
    ");
    $stmt->execute([$selected_warehouse_id]);
    $items = $stmt->fetchAll();
}

// Обработка списания
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['writeoff'])) {
    $item_id = intval($_POST['item_id']);
    $quantity = floatval($_POST['quantity']);
    $reason = trim($_POST['reason']);
    $writeoff_type = $_POST['writeoff_type'];
    
    if ($quantity <= 0) {
        $error = 'Укажите количество для списания';
    } else {
        // Проверяем доступное количество
        $stmt = $pdo->prepare("SELECT quantity FROM warehouse_items WHERE id = ?");
        $stmt->execute([$item_id]);
        $item = $stmt->fetch();
        
        if (!$item) {
            $error = 'Товар не найден';
        } elseif ($item['quantity'] < $quantity) {
            $error = 'Недостаточно товара на складе. Доступно: ' . $item['quantity'];
        } else {
            try {
                $pdo->beginTransaction();
                
                // Списание товара
                $stmt = $pdo->prepare("
                    UPDATE warehouse_items 
                    SET quantity = quantity - ? 
                    WHERE id = ?
                ");
                $stmt->execute([$quantity, $item_id]);
                
                // Запись в историю списаний
                $stmt = $pdo->prepare("
                    INSERT INTO writeoffs 
                    (warehouse_item_id, quantity, reason, type, user_id, created_at)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                $stmt->execute([
                    $item_id, 
                    $quantity, 
                    $reason, 
                    $writeoff_type,
                    $_SESSION['user_id']
                ]);
                
                // Логируем действие
                $stmt = $pdo->prepare("
                    INSERT INTO operation_log 
                    (user_id, action, details, ip_address)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([
                    $_SESSION['user_id'],
                    'goods_writeoff',
                    "Списано товара: {$quantity} шт. Причина: {$reason}",
                    $_SERVER['REMOTE_ADDR']
                ]);
                
                $pdo->commit();
                $success = 'Товар успешно списан';
                
                // Обновляем список товаров
                $items = array_filter($items, fn($item) => $item['id'] != $item_id || $item['quantity'] > $quantity);
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'Ошибка списания: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Списание товара - CRM KKM</title>
    <link rel="stylesheet" href="../../css/style.css">
    <style>
        .writeoff-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .items-list {
            background: white;
            border-radius: 10px;
            padding: 20px;
            max-height: 600px;
            overflow-y: auto;
        }
        
        .item-card {
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .item-card:hover {
            border-color: #3498db;
            background: #f8f9fa;
        }
        
        .item-card.selected {
            border-color: #28a745;
            background: #d4edda;
        }
        
        .writeoff-form {
            background: white;
            border-radius: 10px;
            padding: 25px;
            position: sticky;
            top: 20px;
        }
        
        .quantity-control {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 15px 0;
        }
        
        .qty-input {
            width: 100px;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 5px;
            text-align: center;
        }
        
        .qty-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            border: 1px solid #ddd;
            background: white;
            font-size: 18px;
            cursor: pointer;
        }
        
        .qty-btn:hover {
            background: #f8f9fa;
        }
        
        .available-quantity {
            color: #666;
            font-size: 14px;
            margin-top: 5px;
        }
        
        .reason-types {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px;
            margin: 15px 0;
        }
        
        .reason-type {
            padding: 10px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .reason-type:hover {
            border-color: #3498db;
        }
        
        .reason-type.selected {
            border-color: #28a745;
            background: #d4edda;
        }
        
        .history-section {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-top: 30px;
        }
        
        .history-item {
            padding: 10px;
            border-bottom: 1px solid #f0f0f0;
            font-size: 14px;
        }
        
        .history-item:last-child {
            border-bottom: none;
        }
        
        .writeoff-reason {
            color: #666;
            font-style: italic;
        }
        
        @media (max-width: 992px) {
            .writeoff-container {
                grid-template-columns: 1fr;
            }
            
            .writeoff-form {
                position: static;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-minus-circle"></i> Списание товара</h1>
            <a href="./view.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo $success; ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <!-- Выбор склада -->
        <div class="warehouse-selector" style="background: white; padding: 15px; border-radius: 10px; margin-bottom: 20px;">
            <form method="GET" style="display: flex; gap: 15px; align-items: center;">
                <div style="min-width: 300px;">
                    <select name="warehouse_id" class="form-control" onchange="this.form.submit()">
                        <?php foreach ($warehouses as $warehouse): ?>
                        <option value="<?php echo $warehouse['id']; ?>"
                            <?php echo $selected_warehouse_id == $warehouse['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($warehouse['name']); ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div style="color: #666;">
                    <i class="fas fa-warehouse"></i> 
                    <?php 
                    if ($selected_warehouse_id) {
                        $warehouseIndex = array_search($selected_warehouse_id, array_column($warehouses, 'id'));
                        echo htmlspecialchars($warehouses[$warehouseIndex]['name'] ?? 'Неизвестный склад');
                    }
                    ?>
                </div>
            </form>
        </div>
        
        <div class="writeoff-container">
            <!-- Список товаров -->
            <div class="items-list">
                <h3><i class="fas fa-boxes"></i> Товары на складе</h3>
                <p style="color: #666; margin-bottom: 15px;">Выберите товар для списания</p>
                
                <?php if (count($items) > 0): ?>
                    <?php foreach ($items as $item): ?>
                    <div class="item-card" onclick="selectItem(<?php echo $item['id']; ?>, '<?php echo addslashes($item['name']); ?>', <?php echo $item['current_quantity']; ?>, '<?php echo addslashes($item['barcode']); ?>')"
                         id="item-<?php echo $item['id']; ?>">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <div>
                                <strong><?php echo htmlspecialchars($item['name']); ?></strong>
                                <div style="font-size: 12px; color: #666; margin-top: 5px;">
                                    ШК: <?php echo htmlspecialchars($item['barcode']); ?>
                                </div>
                            </div>
                            <div style="text-align: right;">
                                <div style="font-size: 18px; font-weight: bold; color: #e74c3c;">
                                    <?php echo $item['current_quantity']; ?> шт.
                                </div>
                                <div style="font-size: 14px; color: #666;">
                                    <?php echo number_format($item['price'], 2); ?> ₽/шт.
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="text-align: center; padding: 40px; color: #666;">
                        <i class="fas fa-box-open fa-3x" style="margin-bottom: 20px; color: #ddd;"></i>
                        <h3>Товары не найдены</h3>
                        <p>На выбранном складе нет товаров для списания</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Форма списания -->
            <div class="writeoff-form">
                <h3><i class="fas fa-file-export"></i> Списание товара</h3>
                
                <form method="POST" id="writeoffForm">
                    <input type="hidden" name="writeoff" value="1">
                    <input type="hidden" name="item_id" id="selectedItemId">
                    
                    <div class="form-group">
                        <label>Выбранный товар</label>
                        <input type="text" id="selectedItemName" class="form-control" readonly 
                               placeholder="Выберите товар из списка слева">
                    </div>
                    
                    <div class="form-group">
                        <label>Доступное количество</label>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <input type="text" id="availableQuantity" class="form-control" readonly 
                                   style="width: 120px;">
                            <span>штук</span>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Количество для списания *</label>
                        <div class="quantity-control">
                            <button type="button" class="qty-btn" onclick="changeQuantity(-1)">-</button>
                            <input type="number" name="quantity" id="writeoffQuantity" 
                                   class="qty-input" value="1" min="1" step="1" required>
                            <button type="button" class="qty-btn" onclick="changeQuantity(1)">+</button>
                            <button type="button" class="btn btn-sm btn-secondary" onclick="setMaxQuantity()">
                                Все
                            </button>
                        </div>
                        <div class="available-quantity" id="quantityInfo">
                            Введите количество для списания
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Тип списания *</label>
                        <div class="reason-types">
                            <div class="reason-type" data-type="damage" onclick="selectReasonType('damage')">
                                <i class="fas fa-times-circle"></i>
                                <div>Бой/Порча</div>
                            </div>
                            <div class="reason-type" data-type="expired" onclick="selectReasonType('expired')">
                                <i class="fas fa-calendar-times"></i>
                                <div>Просрочка</div>
                            </div>
                            <div class="reason-type" data-type="theft" onclick="selectReasonType('theft')">
                                <i class="fas fa-user-secret"></i>
                                <div>Кража</div>
                            </div>
                            <div class="reason-type" data-type="other" onclick="selectReasonType('other')">
                                <i class="fas fa-question-circle"></i>
                                <div>Другое</div>
                            </div>
                        </div>
                        <input type="hidden" name="writeoff_type" id="writeoffType" required>
                    </div>
                    
                    <div class="form-group">
                        <label>Причина списания *</label>
                        <textarea name="reason" id="writeoffReason" class="form-control" 
                                  rows="3" placeholder="Укажите причину списания..." required></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>Штрих-код товара</label>
                        <input type="text" id="itemBarcode" class="form-control" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Стоимость списываемого товара</label>
                        <input type="text" id="writeoffValue" class="form-control" readonly 
                               value="0.00 ₽">
                    </div>
                    
                    <div class="modal-actions" style="margin-top: 25px;">
                        <button type="button" class="btn btn-secondary" onclick="resetForm()">
                            <i class="fas fa-redo"></i> Сбросить
                        </button>
                        <button type="submit" class="btn btn-danger" id="submitBtn" disabled>
                            <i class="fas fa-minus-circle"></i> Списать товар
                        </button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- История списаний -->
        <div class="history-section">
            <h3><i class="fas fa-history"></i> Последние списания</h3>
            
            <?php
            $historyStmt = $pdo->prepare("
                SELECT 
                    w.*,
                    n.name as item_name,
                    n.barcode,
                    u.full_name as user_name
                FROM writeoffs w
                JOIN warehouse_items wi ON w.warehouse_item_id = wi.id
                JOIN nomenclatures n ON wi.nomenclature_id = n.id
                JOIN users u ON w.user_id = u.id
                WHERE wi.warehouse_id = ?
                ORDER BY w.created_at DESC
                LIMIT 10
            ");
            $historyStmt->execute([$selected_warehouse_id]);
            $writeoffHistory = $historyStmt->fetchAll();
            ?>
            
            <?php if (count($writeoffHistory) > 0): ?>
                <?php foreach ($writeoffHistory as $record): ?>
                <div class="history-item">
                    <div style="display: flex; justify-content: space-between;">
                        <div>
                            <strong><?php echo htmlspecialchars($record['item_name']); ?></strong>
                            <span style="color: #666; font-size: 12px; margin-left: 10px;">
                                <?php echo $record['barcode']; ?>
                            </span>
                        </div>
                        <div style="color: #e74c3c; font-weight: bold;">
                            -<?php echo $record['quantity']; ?> шт.
                        </div>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-top: 5px; font-size: 12px;">
                        <div class="writeoff-reason">
                            <i class="fas fa-comment"></i> <?php echo htmlspecialchars($record['reason']); ?>
                            <span style="color: #666; margin-left: 10px;">
                                (<?php echo $record['type']; ?>)
                            </span>
                        </div>
                        <div style="color: #666;">
                            <?php echo date('d.m.Y H:i', strtotime($record['created_at'])); ?>
                            <span style="margin-left: 10px;">
                                <i class="fas fa-user"></i> <?php echo htmlspecialchars($record['user_name']); ?>
                            </span>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="text-align: center; padding: 20px; color: #666;">
                    <i class="fas fa-history"></i> История списаний пуста
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        let selectedItemId = null;
        let selectedItemPrice = 0;
        let maxQuantity = 0;
        
        // Выбор товара
        function selectItem(itemId, itemName, quantity, barcode) {
            // Снимаем выделение с предыдущего
            if (selectedItemId) {
                document.getElementById('item-' + selectedItemId).classList.remove('selected');
            }
            
            // Выделяем текущий
            selectedItemId = itemId;
            document.getElementById('item-' + itemId).classList.add('selected');
            
            // Заполняем форму
            document.getElementById('selectedItemId').value = itemId;
            document.getElementById('selectedItemName').value = itemName;
            document.getElementById('availableQuantity').value = quantity;
            document.getElementById('itemBarcode').value = barcode;
            
            // Сохраняем данные для расчетов
            maxQuantity = quantity;
            selectedItemPrice = parseFloat(document.querySelector(`#item-${itemId} [style*="color: #666"]`).textContent.match(/[\d\.]+/)[0]);
            
            // Обновляем информацию о количестве
            updateQuantityInfo();
            
            // Включаем кнопку отправки
            document.getElementById('submitBtn').disabled = false;
        }
        
        // Изменение количества
        function changeQuantity(delta) {
            const input = document.getElementById('writeoffQuantity');
            let newValue = parseInt(input.value) + delta;
            
            if (newValue < 1) newValue = 1;
            if (maxQuantity && newValue > maxQuantity) newValue = maxQuantity;
            
            input.value = newValue;
            updateQuantityInfo();
        }
        
        // Установить максимальное количество
        function setMaxQuantity() {
            if (maxQuantity > 0) {
                document.getElementById('writeoffQuantity').value = maxQuantity;
                updateQuantityInfo();
            }
        }
        
        // Обновление информации о количестве
        function updateQuantityInfo() {
            const quantity = parseInt(document.getElementById('writeoffQuantity').value) || 0;
            const infoElement = document.getElementById('quantityInfo');
            
            if (maxQuantity > 0) {
                const percent = (quantity / maxQuantity * 100).toFixed(1);
                infoElement.innerHTML = `
                    Списание: <strong>${quantity}</strong> из <strong>${maxQuantity}</strong> шт. (${percent}%)
                `;
                
                // Расчет стоимости
                const totalValue = quantity * selectedItemPrice;
                document.getElementById('writeoffValue').value = totalValue.toFixed(2) + ' ₽';
                
                // Цветовое кодирование
                if (quantity > maxQuantity) {
                    infoElement.style.color = '#dc3545';
                } else if (quantity === maxQuantity) {
                    infoElement.style.color = '#e74c3c';
                } else if (quantity > maxQuantity * 0.5) {
                    infoElement.style.color = '#f39c12';
                } else {
                    infoElement.style.color = '#28a745';
                }
            }
        }
        
        // Выбор типа причины
        function selectReasonType(type) {
            // Снимаем выделение
            document.querySelectorAll('.reason-type').forEach(el => {
                el.classList.remove('selected');
            });
            
            // Выделяем выбранный
            document.querySelector(`.reason-type[data-type="${type}"]`).classList.add('selected');
            document.getElementById('writeoffType').value = type;
            
            // Автозаполнение причины по типу
            const reasons = {
                'damage': 'Бой/Порча товара при транспортировке или хранении',
                'expired': 'Истек срок годности товара',
                'theft': 'Недостача при инвентаризации, возможная кража',
                'other': ''
            };
            
            document.getElementById('writeoffReason').value = reasons[type] || '';
        }
        
        // Сброс формы
        function resetForm() {
            // Снимаем выделение с товара
            if (selectedItemId) {
                document.getElementById('item-' + selectedItemId).classList.remove('selected');
            }
            
            // Сбрасываем форму
            document.getElementById('writeoffForm').reset();
            document.getElementById('selectedItemId').value = '';
            document.getElementById('selectedItemName').value = '';
            document.getElementById('availableQuantity').value = '';
            document.getElementById('itemBarcode').value = '';
            document.getElementById('writeoffValue').value = '0.00 ₽';
            document.getElementById('quantityInfo').innerHTML = 'Введите количество для списания';
            document.getElementById('quantityInfo').style.color = '';
            
            // Снимаем выделение с типа причины
            document.querySelectorAll('.reason-type').forEach(el => {
                el.classList.remove('selected');
            });
            
            // Отключаем кнопку отправки
            document.getElementById('submitBtn').disabled = true;
            
            selectedItemId = null;
            selectedItemPrice = 0;
            maxQuantity = 0;
        }
        
        // Валидация формы при отправке
        document.getElementById('writeoffForm').addEventListener('submit', function(e) {
            const quantity = parseInt(document.getElementById('writeoffQuantity').value) || 0;
            const reasonType = document.getElementById('writeoffType').value;
            const reason = document.getElementById('writeoffReason').value.trim();
            
            if (!selectedItemId) {
                e.preventDefault();
                alert('Выберите товар для списания');
                return;
            }
            
            if (quantity <= 0) {
                e.preventDefault();
                alert('Укажите количество для списания');
                return;
            }
            
            if (quantity > maxQuantity) {
                e.preventDefault();
                alert(`Нельзя списать больше ${maxQuantity} шт. (доступное количество)`);
                return;
            }
            
            if (!reasonType) {
                e.preventDefault();
                alert('Выберите тип списания');
                return;
            }
            
            if (!reason) {
                e.preventDefault();
                alert('Укажите причину списания');
                return;
            }
            
            if (!confirm(`Списать ${quantity} шт. выбранного товара?\nЭто действие нельзя отменить.`)) {
                e.preventDefault();
            }
        });
        
        // Автоматический расчет при изменении количества
        document.getElementById('writeoffQuantity').addEventListener('input', updateQuantityInfo);
        
        // Автовыбор типа "Другое" при вводе причины
        document.getElementById('writeoffReason').addEventListener('input', function() {
            if (this.value.trim() && !document.getElementById('writeoffType').value) {
                selectReasonType('other');
            }
        });
    </script>
</body>
</html>