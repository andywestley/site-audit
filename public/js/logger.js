(function () {
    if (typeof window.Logger === 'undefined') {
        window.Logger = {
            log: function (level, message, context = {}) {
                const timestamp = new Date().toISOString();
                const contextStr = Object.keys(context).length ? JSON.stringify(context) : '';
                console.log(`[${timestamp}] [${level}] ${message}`, contextStr);
            },
            info: function (message, context) {
                this.log('INFO', message, context);
            },
            error: function (message, context) {
                console.error(`[${new Date().toISOString()}] [ERROR] ${message}`, context);
            },
            debug: function (message, context) {
                this.log('DEBUG', message, context);
            }
        };
    }
})();
