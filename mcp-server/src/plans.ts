/** Orders that were prepared but not yet placed. A plan is fixed once created: approval applies to exactly it. */
import { randomBytes } from 'node:crypto';
import type { NewOrder } from './shop.ts';

export interface Plan extends NewOrder {
  /** Also the idempotency key of the order, so placing one plan twice cannot create two orders. */
  readonly id: string;
  readonly lines: readonly { sku: string; name: string; quantity: number; unitPriceCents: number }[];
  readonly totalCents: number;
  readonly expiresAt: number;
  approved: boolean;
}

const LIFETIME_MS = 10 * 60 * 1000;
const MAX_PLANS = 100;

export class Plans {
  readonly #plans = new Map<string, Plan>();
  readonly #now: () => number;

  constructor(now: () => number = Date.now) {
    this.#now = now;
  }

  add(contents: Omit<Plan, 'id' | 'expiresAt' | 'approved'>): Plan {
    for (const plan of this.#plans.values()) {
      if (plan.expiresAt <= this.#now()) this.#plans.delete(plan.id);
    }
    if (this.#plans.size >= MAX_PLANS) throw new Error('Too many open plans.');
    const id = randomBytes(16).toString('hex');
    const plan: Plan = { ...contents, id, expiresAt: this.#now() + LIFETIME_MS, approved: false };
    this.#plans.set(id, plan);
    return plan;
  }

  find(id: string): Plan | undefined {
    const plan = this.#plans.get(id);
    return plan !== undefined && plan.expiresAt > this.#now() ? plan : undefined;
  }

  discard(id: string): void {
    this.#plans.delete(id);
  }
}
