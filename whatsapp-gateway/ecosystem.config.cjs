module.exports = {
  apps: [
    {
      name: 'thiqa-whatsapp-gateway',
      script: 'server.mjs',
      cwd: __dirname,
      instances: 1,
      exec_mode: 'fork',
      autorestart: true,
      max_restarts: 20,
      restart_delay: 4000,
      max_memory_restart: '250M',
      env: {
        NODE_ENV: 'production',
        WHATSAPP_GATEWAY_HOST: '127.0.0.1',
        WHATSAPP_GATEWAY_PORT: '3001',
        WA_LOG_LEVEL: 'warn',
      },
    },
  ],
};
