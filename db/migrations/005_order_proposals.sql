-- An order that a program suggests. It becomes an order only when a signed-in person approves it.
CREATE TABLE order_proposals (
    id CHAR(32) CHARACTER SET ascii NOT NULL PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    customer_ref VARCHAR(60) NOT NULL,
    content_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    status ENUM('pending', 'approved', 'declined') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expires_at DATETIME NOT NULL,
    decided_at DATETIME NULL,
    order_id INT UNSIGNED NULL,
    KEY ix_proposals_content (user_id, content_hash),
    CONSTRAINT fk_proposals_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_proposals_order FOREIGN KEY (order_id) REFERENCES orders (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_proposal_items (
    proposal_id CHAR(32) CHARACTER SET ascii NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    quantity INT NOT NULL,
    unit_price_cents INT UNSIGNED NOT NULL,
    PRIMARY KEY (proposal_id, product_id),
    CONSTRAINT fk_proposal_items_proposal FOREIGN KEY (proposal_id) REFERENCES order_proposals (id),
    CONSTRAINT fk_proposal_items_product FOREIGN KEY (product_id) REFERENCES products (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
