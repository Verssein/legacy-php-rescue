/** Runs the real server as a child process and talks to it with a real MCP client, against the real PHP app. */
import { Client } from '@modelcontextprotocol/client';
import { StdioClientTransport } from '@modelcontextprotocol/client/stdio';
import type { TestContext } from 'node:test';
import { fileURLToPath } from 'node:url';
import { Shop } from '../src/shop.ts';

export const SHOP_URL = process.env['SHOP_URL'] ?? 'http://127.0.0.1:8080';
export const READ_TOKEN = 'demo-only-read-token';
export const PROPOSE_TOKEN = 'demo-only-propose-token';
export const shop = new Shop(SHOP_URL, PROPOSE_TOKEN);

export type Era = '2025-11-25' | '2026-07-28';

export interface Agent {
  client: Client;
  call(tool: string, args: Record<string, unknown>): Promise<{ ok: boolean; text: string; data: Record<string, any> }>;
}

export async function connect(
  t: TestContext,
  { token = PROPOSE_TOKEN, era = '2026-07-28', url = SHOP_URL }: { token?: string; era?: Era; url?: string } = {},
): Promise<Agent> {
  const client = new Client(
    { name: 'test-agent', version: '1.0.0' },
    { versionNegotiation: { mode: era === '2026-07-28' ? { pin: era } : 'legacy' } },
  );
  await client.connect(
    new StdioClientTransport({
      command: process.execPath,
      args: [fileURLToPath(new URL('../src/index.ts', import.meta.url))],
      env: { PATH: process.env['PATH'] ?? '', SHOP_URL: url, SHOP_TOKEN: token },
      stderr: 'ignore',
    }),
  );
  t.after(() => client.close());
  return {
    client,
    async call(tool, args) {
      const result = await client.callTool({ name: tool, arguments: args });
      const text = result.content.map((part) => (part.type === 'text' ? part.text : '')).join('\n');
      return { ok: result.isError !== true, text, data: (result.structuredContent ?? {}) as Record<string, any> };
    },
  };
}

/** The person at the website, with their own password. The agent never has access to this. */
export class Person {
  #cookie = '';

  static async signIn(username = 'demo-clerk'): Promise<Person> {
    const person = new Person();
    await person.#send('/login.php', { username, password: 'demo-only', csrf: field(await person.page('/login.php'), 'csrf') });
    return person;
  }

  async page(path: string): Promise<string> {
    return (await this.#send(path)).text();
  }

  async decide(proposalId: string, decision: 'approve' | 'decline'): Promise<void> {
    const csrf = field(await this.page('/order_new.php'), 'csrf');
    const response = await this.#send('/proposals.php', { id: proposalId, decision, csrf });
    if (response.status !== 303) throw new Error(`Deciding ended with status ${response.status}.`);
  }

  async #send(path: string, form?: Record<string, string>): Promise<Response> {
    const response = await fetch(SHOP_URL + path, {
      headers: { Cookie: this.#cookie },
      redirect: 'manual',
      ...(form === undefined ? {} : { method: 'POST', body: new URLSearchParams(form) }),
    });
    const cookie = response.headers.getSetCookie().at(-1);
    if (cookie !== undefined) this.#cookie = cookie.split(';')[0] ?? '';
    return response;
  }
}

function field(page: string, name: string): string {
  const value = new RegExp(`name="${name}" value="([^"]*)"`).exec(page)?.[1];
  if (value === undefined) throw new Error(`The page has no field ${name}.`);
  return value;
}

export async function stockOf(sku: string): Promise<number> {
  const product = (await shop.products()).find((candidate) => candidate.sku === sku);
  if (product === undefined) throw new Error(`No product ${sku}. Run bin/setup-db.php first.`);
  return product.stock;
}
