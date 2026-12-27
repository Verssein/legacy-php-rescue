/** The question a person answers before an order is placed. */
import * as z from 'zod';
import type { Plan } from './plans.ts';

export const approvalSchema = z.object({
  approve: z.boolean().default(false).describe('Place this order'),
});

/** Keeps text on one line and drops invisible characters, so data cannot imitate the rest of the question. */
export function oneLine(text: string): string {
  return text.replace(/[\p{C}\p{Z}\s]+/gu, ' ').trim();
}

export function money(cents: number): string {
  return `$${(cents / 100).toFixed(2)}`;
}

/** Built only from the stored plan, never from what the model says about it. */
export function approvalQuestion(plan: Plan, username: string): string {
  return [
    `Place this order as ${oneLine(username)}?`,
    `Total: ${money(plan.expectedTotalCents)}`,
    ...plan.lines.map(
      (line) =>
        `${line.quantity} x ${oneLine(line.sku)} (${oneLine(line.name)}) at ${money(line.unitPriceCents)}`,
    ),
    `Customer reference, as written by the agent: ${JSON.stringify(oneLine(plan.customerRef))}`,
  ].join('\n');
}
