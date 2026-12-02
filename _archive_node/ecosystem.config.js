module.exports = {
  apps: [
    {
      name: 'focus-api',
      cwd: './apps/api',
      script: 'dist/main.js',
      node_args: '--env-file=.env', // Node 20.6+
      instances: 1, // QR tick / scheduler bitta jarayonda; ko'paytirishdan oldin Redis lock kerak
      max_memory_restart: '700M',
      env: { NODE_ENV: 'production' },
    },
    {
      name: 'focus-web',
      cwd: './apps/web',
      script: 'node_modules/next/dist/bin/next',
      args: 'start -p 3000 -H 127.0.0.1',
      max_memory_restart: '600M',
      env: { NODE_ENV: 'production' },
    },
  ],
};
