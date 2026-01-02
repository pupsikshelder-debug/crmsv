<?php
// debug_kkm.php - диагностика ККТ
?>
<!DOCTYPE html>
<html>
<head>
    <script>var KkmServerAddIn = {};</script>
    <title>Диагностика ККТ</title>
    <style>
        .status { padding: 20px; margin: 10px; border-radius: 10px; }
        .connected { background: green; color: white; }
        .disconnected { background: red; color: white; }
        .info { background: #f0f0f0; padding: 15px; margin: 10px; }
    </style>
</head>
<body>
    <h1>Диагностика подключения ККТ</h1>
    
    <div class="info">
        <h3>Информация о браузере:</h3>
        <p>User Agent: <span id="userAgent"></span></p>
        <p>URL: <span id="currentUrl"></span></p>
    </div>
    
    <div id="kkmStatus" class="status">
        Проверка расширения ККТ...
    </div>
    
    <div class="info">
        <h3>Проверка на разных страницах:</h3>
        <p><a href="/crm_kkm/index.php" target="_blank">Главная страница</a></p>
        <p><a href="/crm_kkm/modules/checks/new_check.php" target="_blank">Страница чека</a></p>
    </div>
    
    <script>
        // Вывод информации
        document.getElementById('userAgent').textContent = navigator.userAgent;
        document.getElementById('currentUrl').textContent = window.location.href;
        
        // Проверка расширения
        function checkKKT() {
            const status = document.getElementById('kkmStatus');
            
            try {
                if (typeof KkmServer !== 'undefined') {
                    status.innerHTML = '<h2>✅ Расширение ККТ обнаружено!</h2>';
                    status.className = 'status connected';
                    
                    // Пробуем выполнить команду
                    KkmServer.Execute(function(result) {
                        console.log('KKM Result:', result);
                        status.innerHTML += '<p>Команда выполнена успешно</p>';
                        if (result) {
                            status.innerHTML += '<pre>' + JSON.stringify(result, null, 2) + '</pre>';
                        }
                    }, { Command: "GetDataKKT" });
                    
                } else {
                    status.innerHTML = '<h2>❌ Расширение ККТ не обнаружено</h2>';
                    status.innerHTML += '<p>Установите расширение KkmServer для работы с ККТ</p>';
                    status.className = 'status disconnected';
                }
            } catch (error) {
                status.innerHTML = '<h2>⚠️ Ошибка проверки</h2>';
                status.innerHTML += '<p>' + error.message + '</p>';
                status.className = 'status disconnected';
            }
        }
        
        // Проверка при загрузке
        document.addEventListener('DOMContentLoaded', checkKKT);
        
        // Кнопка повторной проверки
        document.body.innerHTML += '<button onclick="checkKKT()" style="padding: 10px; margin: 20px;">Проверить снова</button>';
    </script>
</body>
</html>