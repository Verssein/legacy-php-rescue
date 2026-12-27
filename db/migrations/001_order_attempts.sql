-- Identifies one attempt to place an order, so that a retry can be recognised.
-- Both columns are nullable: orders placed before this change have no attempt recorded.
ALTER TABLE orders
    ADD COLUMN attempt_key CHAR(32) CHARACTER SET ascii NULL,
    ADD COLUMN attempt_hash CHAR(64) CHARACTER SET ascii NULL,
    ADD UNIQUE KEY uq_orders_attempt (user_id, attempt_key);
