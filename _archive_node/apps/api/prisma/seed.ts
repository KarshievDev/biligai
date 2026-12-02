import { PrismaClient } from '@prisma/client';
import * as argon2 from 'argon2';

const prisma = new PrismaClient();

/** Birinchi admin va markaz. Parol SEED_ADMIN_PASSWORD env'dan olinadi (kodda saqlanmaydi). */
async function main() {
  const phone = process.env.SEED_ADMIN_PHONE;
  const password = process.env.SEED_ADMIN_PASSWORD;
  if (!phone || !password || password.length < 10) {
    throw new Error('SEED_ADMIN_PHONE va SEED_ADMIN_PASSWORD (>=10 belgi) kerak');
  }
  const center =
    (await prisma.center.findFirst()) ??
    (await prisma.center.create({ data: { name: process.env.SEED_CENTER_NAME ?? 'O\'quv markaz' } }));
  await prisma.user.upsert({
    where: { phone },
    update: {},
    create: {
      centerId: center.id,
      role: 'ADMIN',
      fullName: 'Administrator',
      phone,
      passwordHash: await argon2.hash(password, { type: argon2.argon2id }),
    },
  });
  console.log(`Seed tayyor: markaz ${center.id}, admin ${phone}`);
}

main().finally(() => prisma.$disconnect());
