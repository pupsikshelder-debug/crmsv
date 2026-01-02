<?php
require_once '../../includes/auth_check.php';

// Только для администраторов
if ($_SESSION['permission_group'] !== 'admin') {
    header('Location: ../../index.php');
    exit();
}

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                createDivision();
                break;
            case 'update':
                updateDivision();
                break;
            case 'delete':
                deleteDivision();
                break;
        }
    }
}

// Получаем все подразделения
$stmt = $pdo->prepare("
    SELECT 
        d.*,
        COUNT(DISTINCT w.id) as warehouse_count,
        COUNT(DISTINCT u.id) as user_count
    FROM divisions d
    LEFT JOIN warehouses w ON d.id = w.division_id
    LEFT JOIN users u ON u.id IN (
        SELECT user_id FROM shifts WHERE division_id = d.id GROUP BY user_id
    )
    GROUP BY d.id
    ORDER BY d.created_at DESC
");
$stmt->execute();
$divisions = $stmt->fetchAll();

// Функции обработки
function createDivision() {
    global $pdo;
    
    $name = trim($_POST['name']);
    $address = trim($_POST['address'] ?? '');
    
    if (empty($name)) {
        $_SESSION['error'] = 'Введите название подразделения';
        return;
    }
    
    try {
        $pdo->beginTransaction();
        
        // Создаем подразделение
        $stmt = $pdo->prepare("INSERT INTO divisions (name, address) VALUES (?, ?)");
        $stmt->execute([$name, $address]);
        $division_id = $pdo->lastInsertId();
        
        // Автоматически создаем склад
        $stmt = $pdo->prepare("INSERT INTO warehouses (division_id, name) VALUES (?, ?)");
        $warehouse_name = "Основной склад " . $name;
        $stmt->execute([$division_id, $warehouse_name]);
        
        // Логируем
        $stmt = $pdo->prepare("
            INSERT INTO operation_log (user_id, action, details, ip_address)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            'division_created',
            "Создано подразделение: {$name}",
            $_SERVER['REMOTE_ADDR']
        ]);
        
        $pdo->commit();
        $_SESSION['success'] = 'Подразделение создано успешно!';
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = 'Ошибка: ' . $e->getMessage();
    }
}

function updateDivision() {
    global $pdo;
    
    $id = intval($_POST['id']);
    $name = trim($_POST['name']);
    $address = trim($_POST['address'] ?? '');
    
    try {
        $stmt = $pdo->prepare("UPDATE divisions SET name = ?, address = ? WHERE id = ?");
        $stmt->execute([$name, $address, $id]);
        
        $_SESSION['success'] = 'Подразделение обновлено!';
        
    } catch (Exception $e) {
        $_SESSION['error'] = 'Ошибка: ' . $e->getMessage();
    }
}

function deleteDivision() {
    global $pdo;
    
    $id = intval($_POST['id']);
    
    // Проверяем, нет ли связанных данных
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM shifts WHERE division_id = ?");
    $stmt->execute([$id]);
    $shifts = $stmt->fetch();
    
    if ($shifts['count'] > 0) {
        $_SESSION['error'] = 'Нельзя удалить подразделение с историей смен!';
        return;
    }
    
    try {
        $pdo->beginTransaction();
        
        // Удаляем склады
        $stmt = $pdo->prepare("DELETE FROM warehouses WHERE division_id = ?");
        $stmt->execute([$id]);
        
        // Удаляем подразделение
        $stmt = $pdo->prepare("DELETE FROM divisions WHERE id = ?");
        $stmt->execute([$id]);
        
        // Логируем
        $stmt = $pdo->prepare("
            INSERT INTO operation_log (user_id, action, details, ip_address)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([
            $_SESSION['user_id'],
            'division_deleted',
            "Удалено подразделение ID: {$id}",
            $_SERVER['REMOTE_ADDR']
        ]);
        
        $pdo->commit();
        $_SESSION['success'] = 'Подразделение удалено!';
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error'] = 'Ошибка: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Управление подразделениями - CRM KKM</title>
    <link rel="stylesheet" href="../../css/style.css">
    <style>
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            text-align: center;
        }
        
        .stat-card .number {
            font-size: 36px;
            font-weight: bold;
            color: #3498db;
            margin: 10px 0;
        }
        
        .action-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding: 20px;
            background: white;
            border-radius: 10px;
        }
        
        .division-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid #3498db;
        }
        
        .division-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .division-meta {
            display: flex;
            gap: 20px;
            color: #666;
            font-size: 14px;
        }
        
        .division-meta span {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .division-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        
        .empty-state {
            text-align: center;
            padding: 50px;
            color: #666;
        }
        
        .empty-state i {
            font-size: 48px;
            margin-bottom: 20px;
            color: #ddd;
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <!-- Шапка -->
        <div class="header">
            <h1><i class="fas fa-building"></i> Управление подразделениями</h1>
            <a href="../../index.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
        <!-- Сообщения -->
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
        
        <!-- Статистика -->
        <div class="stats-cards">
            <div class="stat-card">
                <div class="title">Всего подразделений</div>
                <div class="number"><?php echo count($divisions); ?></div>
            </div>
            <div class="stat-card">
                <div class="title">Всего складов</div>
                <div class="number">
                    <?php echo array_sum(array_column($divisions, 'warehouse_count')); ?>
                </div>
            </div>
            <div class="stat-card">
                <div class="title">Активных пользователей</div>
                <div class="number">
                    <?php echo array_sum(array_column($divisions, 'user_count')); ?>
                </div>
            </div>
        </div>
        
        <!-- Панель действий -->
        <div class="action-bar">
            <h2>Список подразделений</h2>
            <button class="btn btn-success" onclick="openCreateModal()">
                <i class="fas fa-plus"></i> Создать подразделение
            </button>
        </div>
        
        <!-- Список подразделений -->
        <div id="divisionsList">
            <?php if (count($divisions) > 0): ?>
                <?php foreach ($divisions as $division): ?>
                <div class="division-card">
                    <div class="division-header">
                        <h3><?php echo htmlspecialchars($division['name']); ?></h3>
                        <div class="division-meta">
                            <span><i class="fas fa-id-card"></i> ID: <?php echo $division['id']; ?></span>
                            <span><i class="fas fa-warehouse"></i> Складов: <?php echo $division['warehouse_count']; ?></span>
                            <span><i class="fas fa-users"></i> Пользователей: <?php echo $division['user_count']; ?></span>
                            <span><i class="fas fa-calendar"></i> Создано: <?php echo date('d.m.Y', strtotime($division['created_at'])); ?></span>
                        </div>
                    </div>
                    
                    <?php if (!empty($division['address'])): ?>
                    <p><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($division['address']); ?></p>
                    <?php endif; ?>
                    
                    <div class="division-actions">
                        <button class="btn btn-primary btn-sm" onclick="editDivision(<?php echo $division['id']; ?>, '<?php echo addslashes($division['name']); ?>', '<?php echo addslashes($division['address']); ?>')">
                            <i class="fas fa-edit"></i> Редактировать
                        </button>
                        <button class="btn btn-danger btn-sm" onclick="deleteDivision(<?php echo $division['id']; ?>, '<?php echo addslashes($division['name']); ?>')">
                            <i class="fas fa-trash"></i> Удалить
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-building"></i>
                    <h3>Нет подразделений</h3>
                    <p>Создайте первое подразделение для начала работы</p>
                    <button class="btn btn-success mt-4" onclick="openCreateModal()">
                        <i class="fas fa-plus"></i> Создать подразделение
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Модальное окно создания -->
    <div id="createModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-plus-circle"></i> Создать подразделение</h2>
                <button class="close-modal" onclick="closeCreateModal()">&times;</button>
            </div>
            
            <form method="POST" id="createForm">
                <input type="hidden" name="action" value="create">
                
                <div class="form-group">
                    <label><i class="fas fa-signature"></i> Название подразделения *</label>
                    <input type="text" name="name" class="form-control" required 
                           placeholder="Например: Магазин 'Центральный'">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-map-marker-alt"></i> Адрес (необязательно)</label>
                    <input type="text" name="address" class="form-control" 
                           placeholder="Адрес подразделения">
                </div>
                
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeCreateModal()">
                        Отмена
                    </button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save"></i> Создать
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Модальное окно редактирования -->
    <div id="editModal" class="modal-overlay">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-edit"></i> Редактировать подразделение</h2>
                <button class="close-modal" onclick="closeEditModal()">&times;</button>
            </div>
            
            <form method="POST" id="editForm">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="editId">
                
                <div class="form-group">
                    <label>Название подразделения *</label>
                    <input type="text" name="name" id="editName" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label>Адрес</label>
                    <input type="text" name="address" id="editAddress" class="form-control">
                </div>
                
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeEditModal()">
                        Отмена
                    </button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Сохранить
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <script>
        // Модальные окна
        function openCreateModal() {
            document.getElementById('createModal').style.display = 'flex';
            document.querySelector('#createForm input[name="name"]').focus();
        }
        
        function closeCreateModal() {
            document.getElementById('createModal').style.display = 'none';
            document.getElementById('createForm').reset();
        }
        
        function openEditModal() {
            document.getElementById('editModal').style.display = 'flex';
        }
        
        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }
        
        // Редактирование подразделения
        function editDivision(id, name, address) {
            document.getElementById('editId').value = id;
            document.getElementById('editName').value = name;
            document.getElementById('editAddress').value = address || '';
            openEditModal();
        }
        
        // Удаление подразделения
        function deleteDivision(id, name) {
            if (!confirm(`Удалить подразделение "${name}"?\nВсе связанные склады также будут удалены.`)) {
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';
            
            const actionInput = document.createElement('input');
            actionInput.type = 'hidden';
            actionInput.name = 'action';
            actionInput.value = 'delete';
            form.appendChild(actionInput);
            
            const idInput = document.createElement('input');
            idInput.type = 'hidden';
            idInput.name = 'id';
            idInput.value = id;
            form.appendChild(idInput);
            
            document.body.appendChild(form);
            form.submit();
        }
        
        // Закрытие по клику вне
        document.querySelectorAll('.modal-overlay').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    this.style.display = 'none';
                }
            });
        });
    </script>
</body>
</html>