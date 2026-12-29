-- Sample schema for the part-number search demo.
CREATE TABLE products (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    part_number VARCHAR(64) NOT NULL,
    normalized_part_number VARCHAR(64) NOT NULL,
    confusable_part_number VARCHAR(64) NOT NULL,
    brand VARCHAR(64) NOT NULL,
    title VARCHAR(160) NOT NULL,
    `condition` ENUM('new', 'refurbished') NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    ports SMALLINT UNSIGNED NULL,
    poe TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_products_normalized (normalized_part_number),
    KEY idx_products_confusable (confusable_part_number),
    KEY idx_products_brand (brand),
    KEY idx_products_condition (`condition`)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE part_aliases (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    product_id INT UNSIGNED NOT NULL,
    alias VARCHAR(64) NOT NULL,
    normalized_alias VARCHAR(64) NOT NULL,
    confusable_alias VARCHAR(64) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_aliases_normalized (normalized_alias),
    KEY idx_aliases_confusable (confusable_alias),
    KEY idx_aliases_product (product_id),
    CONSTRAINT fk_aliases_product FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
