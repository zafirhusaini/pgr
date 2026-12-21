-- Read-only post-import checks. Run in the selected InfinityFree database.
SELECT VERSION() AS engine, DATABASE() AS selected_database;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()
AND TABLE_NAME IN ('users','equipment_items','rentals','rental_items','stock_adjustments','payments','payment_refunds')
ORDER BY TABLE_NAME;
SELECT TABLE_NAME,COLUMN_NAME,EXTRA,GENERATION_EXPRESSION
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
AND COLUMN_NAME IN ('rental_days','active_rental','active_payment')
ORDER BY TABLE_NAME;
SELECT 'users' AS record_type, COUNT(*) AS records FROM users
UNION ALL SELECT 'equipment_items',COUNT(*) FROM equipment_items
UNION ALL SELECT 'rentals',COUNT(*) FROM rentals
UNION ALL SELECT 'rental_items',COUNT(*) FROM rental_items
UNION ALL SELECT 'stock_adjustments',COUNT(*) FROM stock_adjustments
UNION ALL SELECT 'payments',COUNT(*) FROM payments
UNION ALL SELECT 'payment_refunds',COUNT(*) FROM payment_refunds;
SELECT status,provider,environment,COUNT(*) AS transactions,SUM(amount) AS amount
FROM payments GROUP BY status,provider,environment;
SELECT 'rental_user' AS integrity_check, COUNT(*) AS violations FROM rentals r LEFT JOIN users u ON u.id=r.user_id WHERE u.id IS NULL
UNION ALL SELECT 'rental_line',COUNT(*) FROM rental_items i LEFT JOIN rentals r ON r.id=i.rental_id LEFT JOIN equipment_items e ON e.id=i.equipment_id WHERE r.id IS NULL OR e.id IS NULL
UNION ALL SELECT 'payment_rental',COUNT(*) FROM payments p LEFT JOIN rentals r ON r.id=p.rental_id WHERE r.id IS NULL
UNION ALL SELECT 'refund_payment_admin',COUNT(*) FROM payment_refunds f LEFT JOIN payments p ON p.id=f.payment_id LEFT JOIN users u ON u.id=f.administrator_id WHERE p.id IS NULL OR u.id IS NULL
UNION ALL SELECT 'adjustment_dependencies',COUNT(*) FROM stock_adjustments s LEFT JOIN users u ON u.id=s.admin_id LEFT JOIN equipment_items e ON e.id=s.equipment_id WHERE u.id IS NULL OR e.id IS NULL
UNION ALL SELECT 'payment_verification',COUNT(*) FROM payments WHERE (status IN ('paid','refunded'))<>(paid_at IS NOT NULL AND intent_id IS NOT NULL)
UNION ALL SELECT 'refund_state',COUNT(*) FROM payment_refunds f JOIN payments p ON p.id=f.payment_id WHERE f.status='succeeded' AND p.status<>'refunded';
