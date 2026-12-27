/** Runs the real server as a child process and talks to it with a real MCP client, against the real PHP app. */
import { Client } from '@modelcontextprotocol/client';
import { StdioClientTransport } from '@modelcontextprotocol/client/stdio';
import type { TestContext } from 'node:test';
import { fileURLToPath } from 'node:url';
import { Shop } from '../src/shop.ts';

export const SHOP_URL = process.env['SHOP_URL'] ?? 'http://127.0.0.1:8080';
export const READ_TOKEN = 'demo-only-read-token';
export const ORDER_TOKEN = 'demo-only-order-token';
export const shop = new Shop(SHOP_URL, ORDER_TOKEN);

export type Era = '2025-11-25' | '2026-07-28';
export type Person = (question: string) => { action: 'accept' | 'decline' | 'cancel'; content?: { approve: boolean } };

export const approves: Person = () => ({ action: 'accept', content: { approve: true } });
export const declines: Person = () => ({ action: 'decline' });

export interface Agent {
  client: Client;
  /** Every question that reached the person, in order. */
  questions: string[];
  call(tool: string, args: Record<string, unknown>): Promise<{ ok: boolean; text: string; data: Record<string, any> }>;
}

export async function connect(
  t: TestContext,
  options: { person?: Person; token?: string; era?: Era; env?: Record<string, string> },
): Promise<Agent> {
  const { person, token = ORDER_TOKEN, era = '2026-07-28', env = {} } = options;
  const questions: string[] = [];
  const client = new Client(
    { name: 'test-agent', version: '1.0.0' },
    {
      capabilities: person === undefined ? {} : { elicitation: { form: {} } },
      versionNegotiation: { mode: era === '2026-07-28' ? { pin: era } : 'legacy' },
    },
  );
  if (person !== undefined) {
    client.setRequestHandler('elicitation/create', (request) => {
      questions.push(request.params.message);
      return person(request.params.message);
    });
  }
  await client.connect(
    new StdioClientTransport({
      command: process.execPath,
      args: [fileURLToPath(new URL('../src/index.ts', import.meta.url))],
      env: { PATH: process.env['PATH'] ?? '', SHOP_URL, SHOP_TOKEN: token, ...env },
      stderr: 'ignore',
    }),
  );
  t.after(() => client.close());
  return {
    client,
    questions,
    async call(tool, args) {
      const result = await client.callTool({ name: tool, arguments: args });
      const text = result.content.map((part) => (part.type === 'text' ? part.text : '')).join('\n');
      return { ok: result.isError !== true, text, data: (result.structuredContent ?? {}) as Record<string, any> };
    },
  };
}

export async function stockOf(sku: string): Promise<number> {
  const product = (await shop.products()).find((candidate) => candidate.sku === sku);
  if (product === undefined) throw new Error(`No product ${sku}. Run bin/setup-db.php first.`);
  return product.stock;
}
