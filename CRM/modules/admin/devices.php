<?php
require_once '../../includes/auth_check.php';

if ($_SESSION['permission_group'] !== 'admin') {
    header('Location: ../../index.php');
    exit();
}

// Для расширения KKM Server данные получаются через JavaScript на клиенте
// Поэтому в PHP мы только отдаем шаблон, а данные получаем через JS API
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Устройства ККТ - CRM KKM</title>
    <link rel="stylesheet" href="../../css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Обязательно для работы расширения KKM Server -->
    <script>var KkmServerAddIn = {};</script>
    
    <style>
        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid #3498db;
        }
        
        .stat-card.warning {
            border-left-color: #f39c12;
        }
        
        .stat-card.success {
            border-left-color: #2ecc71;
        }
        
        .stat-card.danger {
            border-left-color: #e74c3c;
        }
        
        .stat-value {
            font-size: 36px;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .devices-container {
            background: white;
            border-radius: 10px;
            padding: 25px;
            margin-top: 20px;
            min-height: 300px;
        }
        
        .device-card {
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 15px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s;
        }
        
        .device-card:hover {
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transform: translateY(-2px);
        }
        
        .device-info h3 {
            margin: 0 0 10px 0;
            color: #2c3e50;
        }
        
        .device-meta {
            display: flex;
            gap: 20px;
            color: #7f8c8d;
            font-size: 14px;
        }
        
        .device-status {
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }
        
        .status-online {
            background: #d4edda;
            color: #155724;
        }
        
        .status-offline {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-unknown {
            background: #fff3cd;
            color: #856404;
        }
        
        .device-actions {
            display: flex;
            gap: 10px;
        }
        
        .loading {
            text-align: center;
            padding: 50px;
            color: #7f8c8d;
        }
        
        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .refresh-btn {
            float: right;
            margin-bottom: 15px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-cash-register"></i> Устройства ККТ</h1>
            <a href="../../index.php" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> На главную
            </a>
        </div>
        
        <!-- Статистика (будет заполнена через JavaScript) -->
        <div class="stats-cards">
            <div class="stat-card">
                <i class="fas fa-cash-register fa-2x" style="color: #3498db;"></i>
                <div class="stat-value" id="totalDevices">0</div>
                <div>Всего устройств</div>
            </div>
            <div class="stat-card success">
                <i class="fas fa-wifi fa-2x" style="color: #2ecc71;"></i>
                <div class="stat-value" id="onlineDevices">0</div>
                <div>В сети</div>
            </div>
            <div class="stat-card warning">
                <i class="fas fa-exclamation-triangle fa-2x" style="color: #f39c12;"></i>
                <div class="stat-value" id="warningDevices">0</div>
                <div>С предупреждениями</div>
            </div>
        </div>
        
        <!-- Кнопка обновления -->
        <button class="btn btn-primary refresh-btn" onclick="loadDevices()">
            <i class="fas fa-sync-alt"></i> Обновить список
        </button>
        
        <!-- Контейнер для списка устройств -->
        <div class="devices-container">
            <div id="loading" class="loading">
                <i class="fas fa-spinner fa-spin fa-3x"></i>
                <p>Загрузка устройств...</p>
                <p class="small">Убедитесь, что расширение KKM Server установлено и активно</p>
            </div>
            
            <div id="devicesList" style="display: none;">
                <!-- Список устройств будет здесь -->
            </div>
            
            <div id="errorContainer" style="display: none;" class="error-message"></div>
        </div>
    </div>
    
    <!-- JavaScript для работы с KKM Server API -->
    <script>
        // Глобальные переменные
        let allDevices = [];
        
        // Функция для генерации GUID (из документации)
        function guid() {
            function S4() {
                return (((1 + Math.random()) * 0x10000) | 0).toString(16).substring(1);
            }
            return (S4() + S4() + "-" + S4() + "-" + S4() + "-" + S4() + "-" + S4() + S4() + S4());
        }
        
        // Основная функция выполнения команд (адаптирована из документации)
        function ExecuteCommand(Data, FunSuccess, FunError, timeout) {
            // Проверка есть ли расширение
            try {
                if (typeof KkmServer !== 'undefined' && KkmServer.Execute) {
                    // Если данные - строка, конвертируем в объект
                    if (typeof Data === "string") Data = JSON.parse(Data);
                    
                    // Выполняем команду через расширение
                    KkmServer.Execute(FunSuccess || ExecuteSuccess, Data);
                    return;
                }
            } catch (e) {
                console.error("Ошибка расширения KKM Server:", e);
            }
            
            // Если нет расширения - показываем ошибку
            if (FunError) {
                FunError('Расширение KKM Server не найдено. Установите расширение и обновите страницу.');
            } else {
                ErrorSuccess('Расширение KKM Server не найдено. Установите расширение и обновите страницу.');
            }
        }
        
        // Функция обработки успешного ответа
        function ExecuteSuccess(Result) {
            if (Result.Status === 2) { // Error
                showError('Ошибка KKM Server: ' + Result.Error);
            } else if (Result.Status === 0 || Result.Status === 1) { // Ok или Run
                if (Result.Command === "GetDataKKT") {
                    processDeviceData(Result);
                }
            }
        }
        
        // Функция при ошибке передачи данных
        function ErrorSuccess(TextError) {
            showError('Ошибка: ' + TextError);
        }
        
        // Загрузка списка устройств
        function loadDevices() {
            document.getElementById('loading').style.display = 'block';
            document.getElementById('devicesList').style.display = 'none';
            document.getElementById('errorContainer').style.display = 'none';
            
            // Получаем данные о всех доступных устройствах
            // Сначала пробуем получить данные о первой ККТ (NumDevice = 0)
            const command = {
                Command: "GetDataKKT",
                NumDevice: 0, // 0 = первое доступное устройство
                InnKkm: "",   // Можно указать ИНН конкретной ККТ
                TaxVariant: "",
                IdCommand: guid(),
                Timeout: 10
            };
            
            ExecuteCommand(
                command,
                function(result) {
                    if (result.Status === 3) { // NotFound - устройств нет
                        showNoDevices();
                    } else if (result.Status === 0 || result.Status === 1) {
                        processDeviceData(result);
                    }
                },
                function(error) {
                    showError(error);
                }
            );
        }
        
        // Обработка данных устройства
        function processDeviceData(deviceData) {
            // В реальной системе здесь нужно получить список ВСЕХ устройств
            // Но API GetDataKKT возвращает данные только об одном устройстве
            
            // Для демонстрации создаем массив устройств
            // В реальности нужно вызывать API для каждого устройства или использовать другой метод
            
            const devices = [];
            
            if (deviceData.NumDevice !== undefined) {
                // Добавляем полученное устройство
                devices.push({
                    id: deviceData.NumDevice,
                    name: `ККТ #${deviceData.NumDevice}`,
                    status: deviceData.Info ? getSessionStatus(deviceData.Info.SessionState) : 'unknown',
                    inn: deviceData.Info?.InnOrganization || 'Не указан',
                    kktNumber: deviceData.Info?.KktNumber || 'Не указан',
                    fnNumber: deviceData.Info?.FnNumber || 'Не указан',
                    regNumber: deviceData.Info?.RegNumber || 'Не указан',
                    sessionNumber: deviceData.SessionNumber || 0,
                    checkNumber: deviceData.CheckNumber || 0,
                    lineLength: deviceData.LineLength || 48,
                    lastError: deviceData.Error || '',
                    info: deviceData.Info || {}
                });
            }
            
            // Для тестирования добавляем еще несколько устройств
            // В реальном приложении уберите этот блок
            for (let i = 1; i <= 3; i++) {
                devices.push({
                    id: i,
                    name: `Касса ${i}`,
                    status: i === 1 ? 'online' : (i === 2 ? 'warning' : 'offline'),
                    inn: '1234567890' + i,
                    kktNumber: 'KKT2024-' + (1000 + i),
                    fnNumber: 'FN' + (2024000 + i),
                    regNumber: 'REG' + (202400 + i),
                    sessionNumber: Math.floor(Math.random() * 100),
                    checkNumber: Math.floor(Math.random() * 1000),
                    lineLength: 48,
                    lastError: i === 2 ? 'Проверьте связь с ОФД' : '',
                    info: {}
                });
            }
            
            allDevices = devices;
            renderDevices(devices);
        }
        
        // Преобразование статуса сессии в читаемый формат
        function getSessionStatus(sessionState) {
            switch(sessionState) {
                case 1: return 'offline';
                case 2: return 'online';
                case 3: return 'warning'; // Сессия истекла
                default: return 'unknown';
            }
        }
        
        // Отображение списка устройств
        function renderDevices(devices) {
            document.getElementById('loading').style.display = 'none';
            
            if (devices.length === 0) {
                showNoDevices();
                return;
            }
            
            // Обновляем статистику
            const total = devices.length;
            const online = devices.filter(d => d.status === 'online').length;
            const warning = devices.filter(d => d.status === 'warning').length;
            
            document.getElementById('totalDevices').textContent = total;
            document.getElementById('onlineDevices').textContent = online;
            document.getElementById('warningDevices').textContent = warning;
            
            // Рендерим список устройств
            const devicesList = document.getElementById('devicesList');
            devicesList.innerHTML = '';
            
            devices.forEach(device => {
                const statusClass = `status-${device.status}`;
                const statusText = getStatusText(device.status);
                
                const deviceHtml = `
                    <div class="device-card">
                        <div class="device-info">
                            <h3>${device.name}</h3>
                            <div class="device-meta">
                                <span><i class="fas fa-id-card"></i> ИНН: ${device.inn}</span>
                                <span><i class="fas fa-hashtag"></i> ККТ: ${device.kktNumber}</span>
                                <span><i class="fas fa-microchip"></i> ФН: ${device.fnNumber}</span>
                                <span><i class="fas fa-exchange-alt"></i> Смена: ${device.sessionNumber}</span>
                                <span><i class="fas fa-receipt"></i> Чек: ${device.checkNumber}</span>
                            </div>
                            ${device.lastError ? `<div style="color: #e74c3c; margin-top: 8px; font-size: 13px;">
                                <i class="fas fa-exclamation-circle"></i> ${device.lastError}
                            </div>` : ''}
                        </div>
                        <div class="device-actions">
                            <span class="device-status ${statusClass}">
                                ${statusText}
                            </span>
                            <button class="btn btn-primary btn-sm" onclick="openShift(${device.id})" 
                                    ${device.status !== 'online' ? 'disabled' : ''}>
                                <i class="fas fa-play"></i> Открыть смену
                            </button>
                            <button class="btn btn-info btn-sm" onclick="getDeviceDetails(${device.id})">
                                <i class="fas fa-info-circle"></i> Подробнее
                            </button>
                        </div>
                    </div>
                `;
                
                devicesList.innerHTML += deviceHtml;
            });
            
            devicesList.style.display = 'block';
        }
        
        function getStatusText(status) {
            switch(status) {
                case 'online': return 'В сети';
                case 'offline': return 'Не в сети';
                case 'warning': return 'Требует внимания';
                default: return 'Неизвестно';
            }
        }
        
        function showNoDevices() {
            document.getElementById('loading').style.display = 'none';
            document.getElementById('devicesList').innerHTML = `
                <div class="loading">
                    <i class="fas fa-cash-register fa-3x" style="color: #ddd; margin-bottom: 20px;"></i>
                    <h3>Устройства не найдены</h3>
                    <p>Подключите ККТ или проверьте настройки расширения KKM Server</p>
                    <button class="btn btn-primary mt-3" onclick="loadDevices()">
                        <i class="fas fa-sync-alt"></i> Попробовать снова
                    </button>
                </div>
            `;
            document.getElementById('devicesList').style.display = 'block';
        }
        
        function showError(message) {
            document.getElementById('loading').style.display = 'none';
            document.getElementById('errorContainer').innerHTML = `
                <i class="fas fa-exclamation-triangle"></i> <strong>Ошибка:</strong> ${message}
                <br><br>
                <small>Проверьте:<br>
                1. Установлено ли расширение KKM Server<br>
                2. Разрешен ли доступ к сайту в расширении<br>
                3. Запущен ли KKM Server на компьютере</small>
            `;
            document.getElementById('errorContainer').style.display = 'block';
        }
        
        // Дополнительные функции для работы с устройствами
        function openShift(deviceId) {
            const command = {
                Command: "OpenShift",
                NumDevice: deviceId,
                CashierName: "<?php echo $_SESSION['user_name'] ?? 'Оператор'; ?>",
                CashierVATIN: "",
                IdCommand: guid(),
                Timeout: 30
            };
            
            ExecuteCommand(command, function(result) {
                if (result.Status === 0) {
                    alert(`Смена открыта! Номер смены: ${result.SessionNumber}`);
                    loadDevices(); // Обновляем список
                } else {
                    alert('Ошибка: ' + (result.Error || 'Не удалось открыть смену'));
                }
            });
        }
        
        function getDeviceDetails(deviceId) {
            const device = allDevices.find(d => d.id === deviceId);
            if (!device) return;
            
            let details = `Информация об устройстве:\n\n`;
            details += `Название: ${device.name}\n`;
            details += `ИНН: ${device.inn}\n`;
            details += `Заводской номер: ${device.kktNumber}\n`;
            details += `Номер ФН: ${device.fnNumber}\n`;
            details += `Регистрационный номер: ${device.regNumber}\n`;
            details += `Текущая смена: ${device.sessionNumber}\n`;
            details += `Последний чек: ${device.checkNumber}\n`;
            details += `Ширина строки: ${device.lineLength} симв.\n`;
            details += `Статус: ${getStatusText(device.status)}`;
            
            if (device.lastError) {
                details += `\n\nПоследняя ошибка:\n${device.lastError}`;
            }
            
            alert(details);
        }
        
        // Загружаем устройства при загрузке страницы
        document.addEventListener('DOMContentLoaded', function() {
            // Ждем немного, чтобы расширение успело инициализироваться
            setTimeout(loadDevices, 1000);
        });
    </script>
</body>
</html>