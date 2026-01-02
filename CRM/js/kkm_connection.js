// Общий класс для работы с ККТ
class KKMConnection {
    constructor() {
        this.isConnected = false;
        this.connectionCallbacks = [];
        this.checkConnection();
    }
    
    // Проверка соединения
    checkConnection() {
        try {
            if (typeof KkmServer !== 'undefined') {
                // Пробуем вызвать простую команду
                KkmServer.Execute((result) => {
                    this.isConnected = true;
                    this.updateConnectionStatus(true);
                    this.notifyConnectionChange(true);
                }, { Command: "GetDataKKT" });
            } else {
                this.isConnected = false;
                this.updateConnectionStatus(false);
                this.notifyConnectionChange(false);
            }
        } catch (error) {
            console.error('Ошибка проверки ККТ:', error);
            this.isConnected = false;
            this.updateConnectionStatus(false);
            this.notifyConnectionChange(false);
        }
    }
    
    // Обновление статуса на странице
    updateConnectionStatus(connected) {
        const statusElements = document.querySelectorAll('.connection-status, #connectionStatus');
        
        statusElements.forEach(element => {
            if (connected) {
                element.innerHTML = '<i class="fas fa-wifi"></i> Соединение установлено';
                element.className = element.className.replace(/disconnected/g, '') + ' connected';
                element.style.backgroundColor = '#28a745';
                element.style.color = 'white';
            } else {
                element.innerHTML = '<i class="fas fa-wifi-slash"></i> Нет соединения с ККТ';
                element.className = element.className.replace(/connected/g, '') + ' disconnected';
                element.style.backgroundColor = '#dc3545';
                element.style.color = 'white';
            }
        });
    }
    
    // Уведомление об изменении статуса
    notifyConnectionChange(connected) {
        this.connectionCallbacks.forEach(callback => {
            callback(connected);
        });
    }
    
    // Подписка на изменение статуса
    onConnectionChange(callback) {
        this.connectionCallbacks.push(callback);
    }
    
    // Выполнение команды
    executeCommand(commandData) {
        return new Promise((resolve, reject) => {
            if (this.isConnected && typeof KkmServer !== 'undefined') {
                KkmServer.Execute((result) => {
                    resolve(result);
                }, commandData);
            } else {
                reject(new Error('ККТ не подключена'));
            }
        });
    }
    
    // Открытие смены
    openShift(cashierName, cashierInn = '') {
        return this.executeCommand({
            Command: "OpenShift",
            CashierName: cashierName,
            CashierVATIN: cashierInn,
            NotPrint: false,
            IdCommand: this.generateGuid()
        });
    }
    
    // Печать чека
    printCheck(checkData) {
        const commandData = {
            Command: "RegisterCheck",
            TypeCheck: checkData.type === 'sale' ? 0 : 
                      checkData.type === 'return' ? 1 : 2,
            CashierName: checkData.cashierName,
            IsFiscalCheck: true,
            NotPrint: false,
            CheckStrings: checkData.items.map(item => ({
                Register: {
                    Name: item.name.substring(0, 64),
                    Quantity: item.quantity,
                    Price: item.price,
                    Amount: item.quantity * item.price,
                    Tax: item.tax || 20,
                    SignMethodCalculation: 4,
                    SignCalculationObject: 1
                }
            })),
            Cash: checkData.payment.cash,
            ElectronicPayment: checkData.payment.card,
            IdCommand: this.generateGuid()
        };
        
        return this.executeCommand(commandData);
    }
    
    // Генерация GUID
    generateGuid() {
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
            const r = Math.random() * 16 | 0;
            const v = c === 'x' ? r : (r & 0x3 | 0x8);
            return v.toString(16);
        });
    }
}

// Глобальный экземпляр
window.kkmConnection = new KKMConnection();

// Проверка каждые 5 секунд
setInterval(() => {
    window.kkmConnection.checkConnection();
}, 5000);