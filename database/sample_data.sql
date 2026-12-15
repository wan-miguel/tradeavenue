-- Fictional demo data only. Safe to publish. Run after schema.sql and updates.sql.
-- Demo login:  username = admin   password = ChangeMe123!   (change it immediately)

INSERT INTO `users` (`user_id`, `username`, `password`, `role`, `full_name`) VALUES
(1, 'admin', '$2y$10$m1DvBPi9MjI/mejlV1TqkOpNvaVA5hJz3rp9pn8FLp4h2FP4bZyRe', 'admin', 'Demo Admin');

INSERT INTO `categories` (`cat_id`, `name`, `icon`) VALUES
(1, 'Electronics', 'bx-package'),
(2, 'School Supplies', 'bx-package'),
(3, 'Hardware Supplies', 'bx-package');

INSERT INTO `products` (`prod_id`, `cat_id`, `name`, `description`, `price`, `cost`, `stock`) VALUES
(1, 1, 'USB Flash Drive 32GB', 'Sample item', 250.00, 180.00, 40),
(2, 1, 'Ethernet Cable 5m', 'Sample item', 120.00, 80.00, 25),
(3, 2, 'Ballpen (Black)', 'Sample item', 10.00, 6.00, 200),
(4, 2, 'Notebook 80 leaves', 'Sample item', 35.00, 22.00, 120),
(5, 3, 'Claw Hammer', 'Sample item', 280.00, 190.00, 15),
(6, 3, 'Masking Tape', 'Sample item', 45.00, 30.00, 5);

INSERT INTO `customers` (`cust_id`, `name`, `phone`, `points`) VALUES
(1, 'Sample Customer', '09170000000', 0);
