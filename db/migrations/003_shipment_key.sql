-- Identifies the order to the carrier. The order number cannot do that: numbers start again when the
-- database is rebuilt or restored, and the carrier would answer with somebody else's shipment.
ALTER TABLE orders
    ADD COLUMN shipment_key CHAR(32) CHARACTER SET ascii NULL,
    ADD UNIQUE KEY uq_orders_shipment_key (shipment_key);
