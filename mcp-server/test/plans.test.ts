import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Plans } from '../src/plans.ts';

const contents = { customerRef: 'PO-1', quantityByProductId: { 1: 1 }, unitPriceByProductId: { 1: 100 }, totalCents: 100, lines: [] };

test('a plan can be used for ten minutes and not a moment longer', () => {
  let now = 0;
  const plans = new Plans(() => now);
  const { id } = plans.add(contents);

  now = 10 * 60 * 1000 - 1;
  assert.equal(plans.find(id)?.id, id);
  now += 1;
  assert.equal(plans.find(id), undefined);
});
