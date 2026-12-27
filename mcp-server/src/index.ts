import { serveStdio } from '@modelcontextprotocol/server/stdio';
import { createServer } from './server.ts';
import { Shop } from './shop.ts';

function required(name: string): string {
  const value = process.env[name];
  if (value === undefined || value === '') {
    console.error(`Set ${name}.`);
    process.exit(1);
  }
  return value;
}

const shop = new Shop(required('SHOP_URL'), required('SHOP_TOKEN'));
const session = await shop.session();

// Standard output belongs to the protocol. Everything else goes to standard error.
serveStdio(() => createServer(shop, session.scope));
