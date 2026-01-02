<?php
require_once 'includes/auth_check.php';

// Обработка смены пароля
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Проверки
    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error = 'Заполните все поля';
    } elseif ($new_password !== $confirm_password) {
        $error = 'Новые пароли не совпадают';
    } elseif (strlen($new_password) < 6) {
        $error = 'Пароль должен быть не менее 6 символов';
    } else {
        // Получаем текущий пароль
        $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        
        if ($user && password_verify($current_password, $user['password_hash'])) {
            // Меняем пароль
            $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
            
            $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $stmt->execute([$new_hash, $_SESSION['user_id']]);
            
            // Логируем
            $stmt = $pdo->prepare("
                INSERT INTO operation_log (user_id, action, details, ip_address)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                $_SESSION['user_id'],
                'password_changed',
                'Пользователь сменил пароль',
                $_SERVER['REMOTE_ADDR']
            ]);
            
            $success = 'Пароль успешно изменен!';
        } else {
            $error = 'Текущий пароль неверен';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Настройки - CRM KKM</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .settings-container {
            display: grid;
            grid-template-columns: 250px 1fr;
            gap: 30px;
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .settings-sidebar {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .settings-sidebar ul {
            list-style: none;
            padding: 0;
        }
        
        .settings-sidebar li {
            margin-bottom: 10px;
        }
        
        .settings-sidebar a {
            display: block;
            padding: 12px 15px;
            color: #495057;
            text-decoration: none;
            border-radius: 6px;
            transition: all 0.3s;
        }
        
        .settings-sidebar a:hover {
            background: #f8f9fa;
            color: #3498db;
        }
        
        .settings-sidebar a.active {
            background: #3498db;
            color: white;
        }
        
        .settings-content {
            background: white;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .setting-section {
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 1px solid #eee;
        }
        
        .setting-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }
        
        .user-profile {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .user-avatar {
            width: 80px;
            height: 80px;
            background: #3498db;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            color: white;
        }
        
        .user-info h2 {
            margin: 0 0 5px 0;
        }
        
        .user-info p {
            color: #666;
            margin: 0;
        }
        
        .password-form {
            max-width: 500px;
        }
        
        .password-strength {
            height: 5px;
            background: #eee;
            border-radius: 3px;
            margin-top: 5px;
            overflow: hidden;
        }
        
        .strength-bar {
            height: 100%;
            width: 0;
            transition: width 0.3s, background-color 0.3s;
        }
        
        .strength-weak { background: #dc3545; }
        .strength-medium { background: #ffc107; }
        .strength-strong { background: #28a745; }
        
        .password-requirements {
            font-size: 12px;
            color: #666;
            margin-top: 10px;
        }
        
        .notification-settings {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .notification-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }
        
        .switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }
        
        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 24px;
        }
        
        .slider:before {
            position: absolute;
            content: "";
            height: 16px;
            width: 16px;
            left: 4px;
            bottom: 4px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }
        
        input:checked + .slider {
            background-color: #28a745;
        }
        
        input:checked + .slider:before {
            transform: translateX(26px);
        }
        
        .danger-zone {
            border: 2px solid #dc3545;
            border-radius: 10px;
            padding: 20px;
            background: #fff5f5;
        }
        
        .danger-zone h3 {
            color: #dc3545;
            margin-top: 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-cog"></i> Настройки</h1>
            <a href="index.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
        <div class="settings-container">
            <!-- Сайдбар -->
            <div class="settings-sidebar">
                <ul>
                    <li><a href="#profile" class="active" onclick="showSection('profile')">
                        <i class="fas fa-user"></i> Профиль
                    </a></li>
                    <li><a href="#security" onclick="showSection('security')">
                        <i class="fas fa-shield-alt"></i> Безопасность
                    </a></li>
                    <li><a href="#notifications" onclick="showSection('notifications')">
                        <i class="fas fa-bell"></i> Уведомления
                    </a></li>
                    <?php if ($_SESSION['permission_group'] === 'admin'): ?>
                    <li><a href="#system" onclick="showSection('system')">
                        <i class="fas fa-server"></i> Системные настройки
                    </a></li>
                    <?php endif; ?>
                </ul>
            </div>
            
            <!-- Основной контент -->
            <div class="settings-content">
                <!-- Профиль -->
                <div id="profile-section" class="setting-section">
                    <div class="user-profile">
                        <div class="user-avatar">
                            <i class="fas fa-user"></i>
                        </div>
                        <div class="user-info">
                            <h2><?php echo htmlspecialchars($_SESSION['user_name']); ?></h2>
                            <p><i class="fas fa-envelope"></i> <?php echo $_SESSION['permission_group'] === 'admin' ? 'Администратор' : 'Пользователь'; ?></p>
                            <p><i class="fas fa-store"></i> <?php echo htmlspecialchars($_SESSION['current_division_name'] ?? 'Не выбрано'); ?></p>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label>Ваш ID</label>
                        <input type="text" class="form-control" value="<?php echo $_SESSION['user_id']; ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Дата регистрации</label>
                        <?php
                        $stmt = $pdo->prepare("SELECT created_at FROM users WHERE id = ?");
                        $stmt->execute([$_SESSION['user_id']]);
                        $user = $stmt->fetch();
                        ?>
                        <input type="text" class="form-control" value="<?php echo date('d.m.Y H:i', strtotime($user['created_at'])); ?>" readonly>
                    </div>
                    
                    <div class="form-group">
                        <label>Последний вход</label>
                        <?php
                        $stmt = $pdo->prepare("
                            SELECT created_at FROM operation_log 
                            WHERE user_id = ? AND action = 'login' 
                            ORDER BY created_at DESC LIMIT 1
                        ");
                        $stmt->execute([$_SESSION['user_id']]);
                        $lastLogin = $stmt->fetch();
                        ?>
                        <input type="text" class="form-control" 
                               value="<?php echo $lastLogin ? date('d.m.Y H:i', strtotime($lastLogin['created_at'])) : 'Не найден'; ?>" 
                               readonly>
                    </div>
                </div>
                
                <!-- Безопасность -->
                <div id="security-section" class="setting-section" style="display: none;">
                    <h2><i class="fas fa-shield-alt"></i> Безопасность</h2>
                    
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
                    
                    <form method="POST" class="password-form">
                        <input type="hidden" name="change_password" value="1">
                        
                        <div class="form-group">
                            <label>Текущий пароль *</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        
                        <div class="form-group">
                            <label>Новый пароль *</label>
                            <input type="password" name="new_password" id="newPassword" class="form-control" required
                                   oninput="checkPasswordStrength()">
                            <div class="password-strength">
                                <div class="strength-bar" id="passwordStrength"></div>
                            </div>
                            <div class="password-requirements">
                                <i class="fas fa-info-circle"></i> Минимум 6 символов
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Подтвердите новый пароль *</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                        
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save"></i> Изменить пароль
                        </button>
                    </form>
                    
                    <div class="danger-zone mt-5">
                        <h3><i class="fas fa-exclamation-triangle"></i> Опасная зона</h3>
                        <p>Выход из системы на всех устройствах</p>
                        <button class="btn btn-danger" onclick="logoutAllDevices()">
                            <i class="fas fa-sign-out-alt"></i> Выйти на всех устройствах
                        </button>
                        <small style="color: #666; display: block; margin-top: 10px;">
                            Это действие завершит все активные сессии на других устройствах
                        </small>
                    </div>
                </div>
                
                <!-- Уведомления -->
                <div id="notifications-section" class="setting-section" style="display: none;">
                    <h2><i class="fas fa-bell"></i> Уведомления</h2>
                    
                    <div class="notification-settings">
                        <div class="notification-item">
                            <div>
                                <strong>Чековые уведомления</strong>
                                <p style="color: #666; font-size: 14px; margin: 5px 0 0 0;">
                                    Уведомлять о каждом напечатанном чеке
                                </p>
                            </div>
                            <label class="switch">
                                <input type="checkbox" checked>
                                <span class="slider"></span>
                            </label>
                        </div>
                        
                        <div class="notification-item">
                            <div>
                                <strong>Сменные уведомления</strong>
                                <p style="color: #666; font-size: 14px; margin: 5px 0 0 0;">
                                    Уведомлять об открытии/закрытии смен
                                </p>
                            </div>
                            <label class="switch">
                                <input type="checkbox" checked>
                                <span class="slider"></span>
                            </label>
                        </div>
                        
                        <div class="notification-item">
                            <div>
                                <strong>Оповещения о низких остатках</strong>
                                <p style="color: #666; font-size: 14px; margin: 5px 0 0 0;">
                                    Уведомлять при низком количестве товара
                                </p>
                            </div>
                            <label class="switch">
                                <input type="checkbox">
                                <span class="slider"></span>
                            </label>
                        </div>
                        
                        <div class="notification-item">
                            <div>
                                <strong>Ежедневные отчеты</strong>
                                <p style="color: #666; font-size: 14px; margin: 5px 0 0 0;">
                                    Отправлять отчет по итогам дня
                                </p>
                            </div>
                            <label class="switch">
                                <input type="checkbox">
                                <span class="slider"></span>
                            </label>
                        </div>
                    </div>
                </div>
                
                <!-- Системные настройки (только для админа) -->
                <?php if ($_SESSION['permission_group'] === 'admin'): ?>
                <div id="system-section" class="setting-section" style="display: none;">
                    <h2><i class="fas fa-server"></i> Системные настройки</h2>
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> Эти настройки влияют на всю систему
                    </div>
                    
                    <form method="POST" action="api/save_system_settings.php">
                        <div class="form-group">
                            <label>Название системы</label>
                            <input type="text" name="system_name" class="form-control" 
                                   value="CRM KKM" placeholder="Название вашей CRM">
                        </div>
                        
                        <div class="form-group">
                            <label>Время автоматического выхода (минут)</label>
                            <input type="number" name="session_timeout" class="form-control" 
                                   value="30" min="5" max="480">
                            <small style="color: #666;">Через сколько минут неактивности произойдет автоматический выход</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Разрешить печать без ККТ</label>
                            <select name="allow_print_without_kkm" class="form-control">
                                <option value="1">Да, сохранять чеки без печати</option>
                                <option value="0">Нет, блокировать без ККТ</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Лимит товаров на странице</label>
                            <input type="number" name="items_per_page" class="form-control" 
                                   value="50" min="10" max="500">
                        </div>
                        
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Сохранить системные настройки
                        </button>
                    </form>
                    
                    <div class="danger-zone mt-5">
                        <h3><i class="fas fa-database"></i> Управление базой данных</h3>
                        
                        <button class="btn btn-warning mr-2" onclick="backupDatabase()">
                            <i class="fas fa-download"></i> Создать резервную копию
                        </button>
                        
                        <button class="btn btn-secondary mr-2" onclick="optimizeDatabase()">
                            <i class="fas fa-broom"></i> Оптимизировать базу
                        </button>
                        
                        <button class="btn btn-danger" onclick="clearOldLogs()">
                            <i class="fas fa-trash"></i> Очистить старые логи
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
        // Переключение разделов
        function showSection(sectionId) {
            // Скрыть все разделы
            document.querySelectorAll('.setting-section').forEach(section => {
                section.style.display = 'none';
            });
            
            // Показать выбранный
            document.getElementById(sectionId + '-section').style.display = 'block';
            
            // Обновить активную ссылку
            document.querySelectorAll('.settings-sidebar a').forEach(link => {
                link.classList.remove('active');
            });
            event.target.classList.add('active');
        }
        
        // Проверка силы пароля
        function checkPasswordStrength() {
            const password = document.getElementById('newPassword').value;
            const strengthBar = document.getElementById('passwordStrength');
            
            let strength = 0;
            
            // Длина
            if (password.length >= 6) strength += 25;
            if (password.length >= 10) strength += 25;
            
            // Сложность
            if (/[a-z]/.test(password)) strength += 15;
            if (/[A-Z]/.test(password)) strength += 15;
            if (/[0-9]/.test(password)) strength += 10;
            if (/[^a-zA-Z0-9]/.test(password)) strength += 10;
            
            // Ограничиваем до 100%
            strength = Math.min(strength, 100);
            
            // Обновляем полоску
            strengthBar.style.width = strength + '%';
            
            // Цвет в зависимости от силы
            if (strength < 40) {
                strengthBar.className = 'strength-bar strength-weak';
            } else if (strength < 70) {
                strengthBar.className = 'strength-bar strength-medium';
            } else {
                strengthBar.className = 'strength-bar strength-strong';
            }
        }
        
        // Выход на всех устройствах
        function logoutAllDevices() {
            if (!confirm('Вы уверены? Это действие завершит все активные сессии.')) {
                return;
            }
            
            fetch('api/logout_all.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ user_id: <?php echo $_SESSION['user_id']; ?> })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Все сессии завершены. Вы будете перенаправлены на страницу входа.');
                    window.location.href = 'logout.php?all=1';
                } else {
                    alert('Ошибка: ' + (data.error || 'Неизвестная ошибка'));
                }
            })
            .catch(error => {
                alert('Ошибка сети: ' + error.message);
            });
        }
        
        // Функции для админа
        function backupDatabase() {
            if (confirm('Создать резервную копию базы данных?')) {
                window.open('api/backup_database.php', '_blank');
            }
        }
        
        function optimizeDatabase() {
            if (confirm('Оптимизировать базу данных для увеличения производительности?')) {
                fetch('api/optimize_database.php')
                    .then(response => response.json())
                    .then(data => {
                        alert(data.message || 'Оптимизация завершена');
                    });
            }
        }
        
        function clearOldLogs() {
            const days = prompt('Удалить логи старше скольки дней?', '30');
            if (days && !isNaN(days)) {
                if (confirm(`Удалить логи старше ${days} дней?`)) {
                    fetch('api/clear_logs.php?days=' + days)
                        .then(response => response.json())
                        .then(data => {
                            alert(data.message || 'Логи очищены');
                        });
                }
            }
        }
    </script>
</body>
</html>