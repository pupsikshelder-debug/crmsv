<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once '../../includes/auth_check.php';


if ($_SESSION['permission_group'] !== 'admin') {
    header('Location: ../../index.php');
    exit();
}

// Поиск и фильтрация
$search = $_GET['search'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 50;
$offset = ($page - 1) * $limit;

// Получаем номенклатуры
$where = '';
$params = [];

if ($search) {
    $where = "WHERE n.name LIKE ? OR n.barcode LIKE ?";
    $params = ["%{$search}%", "%{$search}%"];
}

// Вариант 1: Передаём параметры как целые числа
$query = "
    SELECT n.*, COUNT(wi.id) as usage_count
    FROM nomenclatures n
    LEFT JOIN warehouse_items wi ON n.id = wi.nomenclature_id
    {$where}
    GROUP BY n.id
    ORDER BY n.created_at DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($query);

// Привязываем параметры с указанием типа
foreach ($params as $key => $value) {
    if (is_int($key)) {
        $stmt->bindValue($key + 1, $value, PDO::PARAM_STR);
    } else {
        $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }
}

// LIMIT и OFFSET передаём как целые числа
$stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);

$stmt->execute();
$nomenclatures = $stmt->fetchAll();

// Общее количество для пагинации
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM nomenclatures n {$where}");
$stmt->execute($params);
$total = $stmt->fetch()['total'];
$totalPages = ceil($total / $limit);

// Обработка действий
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                createNomenclature();
                break;
            case 'update':
                updateNomenclature();
                break;
            case 'delete':
                deleteNomenclature();
                break;
            case 'import':
                importNomenclature();
                break;
        }
    }
}

function createNomenclature() {
    global $pdo;
    
    $name = trim($_POST['name']);
    $barcode = trim($_POST['barcode']);
    $description = trim($_POST['description'] ?? '');
    
    if (empty($name) || empty($barcode)) {
        $_SESSION['error'] = 'Заполните обязательные поля';
        return;
    }
    
    // Проверяем уникальность штрих-кода
    $stmt = $pdo->prepare("SELECT id FROM nomenclatures WHERE barcode = ?");
    $stmt->execute([$barcode]);
    
    if ($stmt->fetch()) {
        $_SESSION['error'] = 'Штрих-код уже используется';
        return;
    }
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO nomenclatures (name, barcode, description)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$name, $barcode, $description]);
        
        $_SESSION['success'] = 'Номенклатура создана';
        
    } catch (Exception $e) {
        $_SESSION['error'] = 'Ошибка: ' . $e->getMessage();
    }
}

function updateNomenclature() {
    global $pdo;
    
    $id = intval($_POST['id']);
    $name = trim($_POST['name']);
    $barcode = trim($_POST['barcode']);
    $description = trim($_POST['description'] ?? '');
    
    // Проверяем уникальность штрих-кода (кроме текущей записи)
    $stmt = $pdo->prepare("SELECT id FROM nomenclatures WHERE barcode = ? AND id != ?");
    $stmt->execute([$barcode, $id]);
    
    if ($stmt->fetch()) {
        $_SESSION['error'] = 'Штрих-код уже используется';
        return;
    }
    
    try {
        $stmt = $pdo->prepare("
            UPDATE nomenclatures 
            SET name = ?, barcode = ?, description = ?
            WHERE id = ?
        ");
        $stmt->execute([$name, $barcode, $description, $id]);
        
        $_SESSION['success'] = 'Номенклатура обновлена';
        
    } catch (Exception $e) {
        $_SESSION['error'] = 'Ошибка: ' . $e->getMessage();
    }
}

function deleteNomenclature() {
    global $pdo;
    
    $id = intval($_POST['id']);
    
    // Проверяем использование
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count 
        FROM warehouse_items 
        WHERE nomenclature_id = ?
    ");
    $stmt->execute([$id]);
    $usage = $stmt->fetch();
    
    if ($usage['count'] > 0) {
        $_SESSION['error'] = 'Номенклатура используется на складах';
        return;
    }
    
    try {
        $stmt = $pdo->prepare("DELETE FROM nomenclatures WHERE id = ?");
        $stmt->execute([$id]);
        
        $_SESSION['success'] = 'Номенклатура удалена';
        
    } catch (Exception $e) {
        $_SESSION['error'] = 'Ошибка: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Номенклатура - CRM KKM</title>
    <link rel="stylesheet" href="../../css/style.css">
    <style>
        .search-bar {
            background: white;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            gap: 15px;
            align-items: center;
        }
        
        .search-input {
            flex: 1;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
        }
        
        .nomenclature-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            border-left: 4px solid #3498db;
        }
        
        .nomenclature-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .barcode {
            font-family: monospace;
            background: #f8f9fa;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 14px;
            color: #666;
        }
        
        .usage-badge {
            background: #e3f2fd;
            color: #1976d2;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 12px;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            gap: 10px;
            margin-top: 30px;
        }
        
        .page-link {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            color: #3498db;
        }
        
        .page-link.active {
            background: #3498db;
            color: white;
            border-color: #3498db;
        }
        
        .empty-state {
            text-align: center;
            padding: 50px;
            color: #666;
        }
        
        .bulk-actions {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-box"></i> Управление номенклатурой</h1>
            <a href="../../index.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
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
        
        <!-- Поиск и фильтры -->
        <div class="search-bar">
            <form method="GET" style="flex: 1; display: flex; gap: 10px;">
                <input type="text" 
                       name="search" 
                       class="search-input" 
                       placeholder="Поиск по названию или штрих-коду..."
                       value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-search"></i> Найти
                </button>
                <?php if ($search): ?>
                <a href="?" class="btn btn-secondary">Сбросить</a>
                <?php endif; ?>
            </form>
            
            <button class="btn btn-success" onclick="openCreateModal()">
                <i class="fas fa-plus"></i> Добавить
            </button>
        </div>
        
        <!-- Статистика -->
        <div class="stats-cards" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px; margin-bottom: 20px;">
            <div class="card">
                <h3>Всего номенклатур</h3>
                <div style="font-size: 32px; font-weight: bold; color: #3498db;">
                    <?php echo $total; ?>
                </div>
            </div>
            <div class="card">
                <h3>Используется на складах</h3>
                <div style="font-size: 32px; font-weight: bold; color: #2ecc71;">
                    <?php 
                        $stmt = $pdo->prepare("SELECT COUNT(DISTINCT nomenclature_id) as count FROM warehouse_items");
                        $stmt->execute();
                        echo $stmt->fetch()['count'];
                    ?>
                </div>
            </div>
        </div>
        
        <!-- Список номенклатур -->
        <div id="nomenclatureList">
            <?php if (count($nomenclatures) > 0): ?>
                <?php foreach ($nomenclatures as $item): ?>
                <div class="nomenclature-card">
                    <div class="nomenclature-header">
                        <div>
                            <h3 style="margin: 0;"><?php echo htmlspecialchars($item['name']); ?></h3>
                            <div class="barcode mt-2">
                                <i class="fas fa-barcode"></i> <?php echo htmlspecialchars($item['barcode']); ?>
                            </div>
                        </div>
                        <div class="usage-badge">
                            <i class="fas fa-warehouse"></i> Используется: <?php echo $item['usage_count']; ?> раз
                        </div>
                    </div>
                    
                    <?php if (!empty($item['description'])): ?>
                    <p style="color: #666; margin: 10px 0;"><?php echo htmlspecialchars($item['description']); ?></p>
                    <?php endif; ?>
                    
                    <div class="division-meta" style="display: flex; gap: 15px; color: #888; font-size: 13px;">
                        <span>ID: <?php echo $item['id']; ?></span>
                        <span>Создана: <?php echo date('d.m.Y', strtotime($item['created_at'])); ?></span>
                    </div>
                    
                    <div class="division-actions" style="margin-top: 15px;">
                        <button class="btn btn-primary btn-sm" onclick="editItem(<?php echo $item['id']; ?>, '<?php echo addslashes($item['name']); ?>', '<?php echo addslashes($item['barcode']); ?>', '<?php echo addslashes($item['description'] ?? ''); ?>')">
                            <i class="fas fa-edit"></i> Редактировать
                        </button>
                        <button class="btn btn-danger btn-sm" onclick="deleteItem(<?php echo $item['id']; ?>, '<?php echo addslashes($item['name']); ?>')">
                            <i class="fas fa-trash"></i> Удалить
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-box-open fa-3x" style="margin-bottom: 20px; color: #ddd;"></i>
                    <h3>Номенклатура не найдена</h3>
                    <p><?php echo $search ? 'Попробуйте другой запрос' : 'Добавьте первую номенклатуру'; ?></p>
                    <button class="btn btn-success mt-4" onclick="openCreateModal()">
                        <i class="fas fa-plus"></i> Добавить номенклатуру
                    </button>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Пагинация -->
        <?php if ($totalPages > 1): ?>
        <div class="pagination">
            <?php if ($page > 1): ?>
            <a href="?page=<?php echo $page-1; ?>&search=<?php echo urlencode($search); ?>" class="page-link">
                <i class="fas fa-chevron-left"></i> Назад
            </a>
            <?php endif; ?>
            
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <?php if ($i == $page): ?>
                <span class="page-link active"><?php echo $i; ?></span>
                <?php else: ?>
                <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>" class="page-link">
                    <?php echo $i; ?>
                </a>
                <?php endif; ?>
            <?php endfor; ?>
            
            <?php if ($page < $totalPages): ?>
            <a href="?page=<?php echo $page+1; ?>&search=<?php echo urlencode($search); ?>" class="page-link">
                Вперед <i class="fas fa-chevron-right"></i>
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
    
    <!-- Модальные окна -->
    <?php include 'modals.php'; ?>
    
    <script>
        // Модальные окна
        function openCreateModal() {
            document.getElementById('createModal').style.display = 'flex';
            document.getElementById('createName').focus();
        }
        
        function closeCreateModal() {
            document.getElementById('createModal').style.display = 'none';
            document.getElementById('createForm').reset();
        }
        
        function openEditModal() {
            document.getElementById('editModal').style.display = 'flex';
            document.getElementById('editName').focus();
        }
        
        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
        }
        
        // Редактирование
        function editItem(id, name, barcode, description) {
            document.getElementById('editId').value = id;
            document.getElementById('editName').value = name;
            document.getElementById('editBarcode').value = barcode;
            document.getElementById('editDescription').value = description || '';
            openEditModal();
        }
        
        // Удаление
        function deleteItem(id, name) {
            if (!confirm(`Удалить номенклатуру "${name}"?`)) {
                return;
            }
            
            const form = document.createElement('form');
            form.method = 'POST';
            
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
    </script>
</body>
</html>