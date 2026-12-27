/** Client for the PHP application's JSON API. The rules live there; nothing here decides about stock. */
import * as z from 'zod';

const session = z.object({ username: z.string(), scope: z.enum(['read', 'order']) });
const products = z.object({
  products: z.array(
    z.object({ id: z.int(), sku: z.string(), name: z.string(), price_cents: z.int(), stock: z.int() }),
  ),
});
const order = z.object({
  order: z.object({
    id: z.int(),
    customer_ref: z.string(),
    placed_by: z.string(),
    created_at: z.string(),
    tracking_code: z.string().nullable(),
    items: z.array(
      z.object({ sku: z.string(), name: z.string(), quantity: z.int(), unit_price_cents: z.int() }),
    ),
  }),
});
const placed = z.object({ order_id: z.int() });
const failure = z.object({ error: z.object({ code: z.string(), message: z.string() }) });

export type Session = z.infer<typeof session>;
export type Product = z.infer<typeof products>['products'][number];

export interface NewOrder {
  customerRef: string;
  quantityByProductId: Record<string, number>;
  unitPriceByProductId: Record<string, number>;
}

/** The application answered, and the answer was no. Its message is safe to show. */
export class Refused extends Error {}

/** There was no usable answer, so the request may or may not have taken effect. */
export class NoAnswer extends Error {}

export class Shop {
  readonly #url: string;
  readonly #token: string;

  constructor(url: string, token: string) {
    this.#url = url;
    this.#token = token;
  }

  session(): Promise<Session> {
    return this.#call(session, '/api/session.php');
  }

  async products(): Promise<Product[]> {
    return (await this.#call(products, '/api/products.php')).products;
  }

  async order(id: number): Promise<z.infer<typeof order>['order']> {
    return (await this.#call(order, `/api/order.php?id=${id}`)).order;
  }

  /** Safe to repeat with the same key: the application returns the order that the first call created. */
  async placeOrder(key: string, newOrder: NewOrder): Promise<number> {
    const answer = await this.#call(placed, '/api/orders.php', {
      method: 'POST',
      headers: { 'Idempotency-Key': key },
      body: JSON.stringify({
        customer_ref: newOrder.customerRef,
        quantity: newOrder.quantityByProductId,
        expected_unit_price_cents: newOrder.unitPriceByProductId,
      }),
    });
    return answer.order_id;
  }

  async #call<T>(schema: z.ZodType<T>, path: string, init: RequestInit = {}): Promise<T> {
    let status: number;
    let body: unknown;
    try {
      const response = await fetch(this.#url + path, {
        ...init,
        headers: { ...init.headers, Authorization: `Bearer ${this.#token}` },
        redirect: 'error',
        signal: AbortSignal.timeout(5000),
      });
      status = response.status;
      body = await response.json();
    } catch (cause) {
      throw new NoAnswer('The shop application did not answer.', { cause });
    }
    if (status >= 400 && status < 500) {
      throw new Refused(failure.safeParse(body).data?.error.message ?? `The shop refused with status ${status}.`);
    }
    const parsed = schema.safeParse(body);
    if (status >= 500 || !parsed.success) {
      throw new NoAnswer(`The shop application failed with status ${status}.`);
    }
    return parsed.data;
  }
}
