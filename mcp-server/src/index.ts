import { serveStdio } from '@modelcontextprotocol/server/stdio';
import { createAudit } from './audit.ts';
import { Plans } from './plans.ts';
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
const audit = createAudit(process.env['AUDIT_LOG'], session.username);
const plans = new Plans();

// Standard output belongs to the protocol. Everything else goes to standard error.
serveStdio(() => createServer({ shop, session, plans, audit }));
