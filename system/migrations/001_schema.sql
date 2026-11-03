-- NC Printing Supply billing — MySQL 5.7+ / MariaDB 10.2+
-- Money: BIGINT satang. Quantity: DECIMAL(14,3). VAT rate: INT basis points (700 = 7%).

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(10) NOT NULL DEFAULT 'staff',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY la_ip (ip, attempted_at),
  KEY la_email (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  id TINYINT PRIMARY KEY,
  company_name VARCHAR(200) NOT NULL DEFAULT '',
  brand_name VARCHAR(100) NOT NULL DEFAULT '',
  business_desc VARCHAR(200) NOT NULL DEFAULT '',
  address TEXT NOT NULL,
  tax_id VARCHAR(20) NOT NULL DEFAULT '',
  branch VARCHAR(50) NOT NULL DEFAULT '',
  phone VARCHAR(50) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  website VARCHAR(200) NOT NULL DEFAULT '',
  logo_data_url MEDIUMTEXT NOT NULL,
  bank_accounts TEXT NOT NULL,
  default_vat_mode VARCHAR(10) NOT NULL DEFAULT 'exclusive',
  default_vat_rate_bp INT NOT NULL DEFAULT 700,
  doc_formats TEXT NOT NULL,
  default_notes TEXT NOT NULL,
  sale_stock_mode VARCHAR(20) NOT NULL DEFAULT 'block',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  tax_id VARCHAR(20) NOT NULL DEFAULT '',
  branch VARCHAR(50) NOT NULL DEFAULT '',
  address TEXT NOT NULL,
  contact VARCHAR(100) NOT NULL DEFAULT '',
  phone VARCHAR(50) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  note TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE vendors LIKE customers;

CREATE TABLE images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  mime VARCHAR(20) NOT NULL,
  file VARCHAR(100) NOT NULL,       -- stored under storage/images/
  width INT NOT NULL,
  height INT NOT NULL,
  bytes INT NOT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(200) NOT NULL,
  category VARCHAR(100) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  unit VARCHAR(30) NOT NULL DEFAULT 'ชิ้น',
  price BIGINT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  track_stock TINYINT(1) NOT NULL DEFAULT 0,
  min_stock DECIMAL(14,3) NOT NULL DEFAULT 0,
  cost BIGINT NOT NULL DEFAULT 0,
  image_id INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_products_image FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_components (
  product_id INT NOT NULL,
  component_id INT NOT NULL,
  qty DECIMAL(14,3) NOT NULL,
  PRIMARY KEY (product_id, component_id),
  CONSTRAINT fk_pc_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_component FOREIGN KEY (component_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE doc_sequences (
  doc_type VARCHAR(10) NOT NULL,
  period VARCHAR(10) NOT NULL,
  last_no INT NOT NULL,
  PRIMARY KEY (doc_type, period)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  doc_type VARCHAR(2) NOT NULL,
  doc_no VARCHAR(40) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  issue_date DATE NOT NULL,
  due_date DATE NULL,
  reference VARCHAR(100) NOT NULL DEFAULT '',
  customer_id INT NULL,
  cust_name VARCHAR(200) NOT NULL,
  cust_tax_id VARCHAR(20) NOT NULL DEFAULT '',
  cust_branch VARCHAR(50) NOT NULL DEFAULT '',
  cust_address TEXT NOT NULL,
  cust_contact VARCHAR(100) NOT NULL DEFAULT '',
  cust_phone VARCHAR(50) NOT NULL DEFAULT '',
  vat_mode VARCHAR(10) NOT NULL,
  vat_rate_bp INT NOT NULL DEFAULT 700,
  subtotal BIGINT NOT NULL,
  discount BIGINT NOT NULL DEFAULT 0,
  vat_base BIGINT NOT NULL,
  vat BIGINT NOT NULL,
  total BIGINT NOT NULL,
  deposit BIGINT NOT NULL DEFAULT 0,
  paid_this_time BIGINT NULL,          -- receipts issued for one payment
  is_sale_root TINYINT(1) NOT NULL DEFAULT 0,
  notes TEXT NOT NULL,
  source_id INT NULL,
  reason VARCHAR(500) NOT NULL DEFAULT '',  -- credit/debit note reason
  orig_value BIGINT NULL,                   -- pre-VAT value of the original when a note was issued
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY documents_type_no (doc_type, doc_no),
  KEY documents_type_date (doc_type, issue_date),
  KEY documents_customer (customer_id),
  KEY documents_source (source_id),
  CONSTRAINT fk_documents_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  CONSTRAINT fk_documents_source FOREIGN KEY (source_id) REFERENCES documents(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE document_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  document_id INT NOT NULL,
  position INT NOT NULL,
  product_id INT NULL,
  description TEXT NOT NULL,
  qty DECIMAL(14,3) NOT NULL,
  unit VARCHAR(30) NOT NULL DEFAULT '',
  unit_price BIGINT NOT NULL,
  discount BIGINT NOT NULL DEFAULT 0,
  amount BIGINT NOT NULL,
  KEY items_doc (document_id, position),
  CONSTRAINT fk_items_doc FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  document_id INT NOT NULL,
  paid_at DATE NOT NULL,
  amount BIGINT NOT NULL,
  method VARCHAR(10) NOT NULL,
  reference VARCHAR(100) NOT NULL DEFAULT '',
  note VARCHAR(500) NOT NULL DEFAULT '',
  receipt_id INT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY payments_doc (document_id),
  CONSTRAINT fk_payments_doc FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE,
  CONSTRAINT fk_payments_receipt FOREIGN KEY (receipt_id) REFERENCES documents(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchases (
  id INT AUTO_INCREMENT PRIMARY KEY,
  doc_no VARCHAR(40) NOT NULL UNIQUE,
  vendor_id INT NULL,
  vendor_name VARCHAR(200) NOT NULL,
  vendor_tax_id VARCHAR(20) NOT NULL DEFAULT '',
  vendor_branch VARCHAR(50) NOT NULL DEFAULT '',
  tax_invoice_no VARCHAR(50) NOT NULL DEFAULT '',
  tax_invoice_date DATE NOT NULL,
  tax_period VARCHAR(7) NOT NULL,
  category VARCHAR(100) NOT NULL DEFAULT '',
  description VARCHAR(500) NOT NULL DEFAULT '',
  vat_rate_bp INT NOT NULL DEFAULT 700,
  vat_base BIGINT NOT NULL,
  vat BIGINT NOT NULL,
  total BIGINT NOT NULL,
  claimable TINYINT(1) NOT NULL DEFAULT 1,
  paid TINYINT(1) NOT NULL DEFAULT 0,
  paid_date DATE NULL,
  notes TEXT NOT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY purchases_period (tax_period),
  KEY purchases_vendor (vendor_id),
  KEY purchases_invoice (vendor_tax_id, tax_invoice_no),
  CONSTRAINT fk_purchases_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE purchase_orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  po_no VARCHAR(40) NOT NULL UNIQUE,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  vendor_id INT NULL,
  vendor_name VARCHAR(200) NOT NULL,
  vendor_tax_id VARCHAR(20) NOT NULL DEFAULT '',
  vendor_branch VARCHAR(50) NOT NULL DEFAULT '',
  vendor_address TEXT NOT NULL,
  vendor_contact VARCHAR(100) NOT NULL DEFAULT '',
  vendor_phone VARCHAR(50) NOT NULL DEFAULT '',
  order_date DATE NOT NULL,
  expected_date DATE NULL,
  reference VARCHAR(100) NOT NULL DEFAULT '',
  vat_mode VARCHAR(10) NOT NULL,
  vat_rate_bp INT NOT NULL DEFAULT 700,
  subtotal BIGINT NOT NULL,
  discount BIGINT NOT NULL DEFAULT 0,
  vat_base BIGINT NOT NULL,
  vat BIGINT NOT NULL,
  total BIGINT NOT NULL,
  notes TEXT NOT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY po_vendor (vendor_id),
  CONSTRAINT fk_po_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE po_lines (
  id INT AUTO_INCREMENT PRIMARY KEY,
  po_id INT NOT NULL,
  position INT NOT NULL,
  product_id INT NULL,
  description TEXT NOT NULL,
  qty DECIMAL(14,3) NOT NULL,
  unit VARCHAR(30) NOT NULL DEFAULT '',
  unit_price BIGINT NOT NULL,
  discount BIGINT NOT NULL DEFAULT 0,
  amount BIGINT NOT NULL,
  KEY po_lines_po (po_id, position),
  CONSTRAINT fk_pol_po FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_pol_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_txns (
  id INT AUTO_INCREMENT PRIMARY KEY,
  txn_no VARCHAR(40) NOT NULL UNIQUE,
  kind VARCHAR(10) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'posted',
  txn_date DATE NOT NULL,
  vendor_id INT NULL,
  vendor_name VARCHAR(200) NOT NULL DEFAULT '',
  po_id INT NULL,
  document_id INT NULL,              -- the sales job the materials were used for
  reference VARCHAR(100) NOT NULL DEFAULT '',
  note TEXT NOT NULL,
  auto TINYINT(1) NOT NULL DEFAULT 0, -- created by a sales document
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  voided_at DATETIME NULL,
  KEY stock_txns_date (txn_date),
  KEY stock_txns_po (po_id),
  KEY stock_txns_document (document_id),
  CONSTRAINT fk_st_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE SET NULL,
  CONSTRAINT fk_st_po FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE SET NULL,
  CONSTRAINT fk_st_document FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- qty is signed: + into stock (receive, count up), − out of stock (issue, count down)
CREATE TABLE stock_lines (
  id INT AUTO_INCREMENT PRIMARY KEY,
  txn_id INT NOT NULL,
  product_id INT NOT NULL,
  po_line_id INT NULL,
  doc_item_id INT NULL,
  qty DECIMAL(14,3) NOT NULL,
  unit_cost BIGINT NOT NULL DEFAULT 0,
  note VARCHAR(200) NOT NULL DEFAULT '',
  KEY stock_lines_product (product_id),
  KEY stock_lines_po_line (po_line_id),
  KEY stock_lines_doc_item (doc_item_id),
  CONSTRAINT fk_sl_txn FOREIGN KEY (txn_id) REFERENCES stock_txns(id) ON DELETE CASCADE,
  CONSTRAINT fk_sl_product FOREIGN KEY (product_id) REFERENCES products(id),
  CONSTRAINT fk_sl_po_line FOREIGN KEY (po_line_id) REFERENCES po_lines(id) ON DELETE SET NULL,
  CONSTRAINT fk_sl_doc_item FOREIGN KEY (doc_item_id) REFERENCES document_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_txn_images (
  txn_id INT NOT NULL,
  image_id INT NOT NULL,
  caption VARCHAR(200) NOT NULL DEFAULT '',
  position INT NOT NULL DEFAULT 0,
  PRIMARY KEY (txn_id, image_id),
  CONSTRAINT fk_sti_txn FOREIGN KEY (txn_id) REFERENCES stock_txns(id) ON DELETE CASCADE,
  CONSTRAINT fk_sti_image FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE schema_migrations (
  name VARCHAR(100) PRIMARY KEY,
  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
