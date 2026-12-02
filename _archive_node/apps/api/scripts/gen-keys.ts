import { generateKeyPairSync, randomBytes } from 'crypto';

const { privateKey, publicKey } = generateKeyPairSync('ed25519');
console.log('# .env ga qo\'shing (private key hech qachon repo\'ga kirmasin)');
console.log(`LOCK_SIGNING_PRIVATE_KEY=${privateKey.export({ format: 'der', type: 'pkcs8' }).toString('base64')}`);
console.log(`LOCK_SIGNING_PUBLIC_KEY=${publicKey.export({ format: 'der', type: 'spki' }).toString('base64')}`);
console.log(`JWT_ACCESS_SECRET=${randomBytes(48).toString('base64')}`);
console.log(`DATA_ENCRYPTION_KEY=${randomBytes(32).toString('base64')}`);
console.log('# LOCK_SIGNING_PUBLIC_KEY ni mobil ilovaga pin qilish uchun saqlang.');
