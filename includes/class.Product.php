<?php
/**
 * QuickPOS Product Model (class.Product.php)
 * Handles all CRUD operations and inventory logic for the 'products' table.
 */

class Product {
    private $pdo;
    private $table_name = "products";

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Retrieves all active products with their category name for the cashier interface.
     * @return array List of products.
     */
    public function getAllActiveproducts(): array {
        // Include pharmacy fields and basic batch info (total quantity & nearest expiry)
        $sql = "SELECT 
                    p.id,
                    p.item_name,
                    p.generic_name,
                    p.strength,
                    p.form,
                    p.is_prescription_only,
                    p.sku,
                    p.selling_price,
                    p.price_usd,
                    p.cost_price,
                    p.quantity,
                    p.is_active,
                    p.category_id,
                    c.category_name,
                    COALESCE(SUM(pb.quantity), 0) AS batch_quantity,
                    MIN(pb.expiry_date) AS nearest_expiry
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                LEFT JOIN product_batches pb ON pb.product_id = p.id
                WHERE p.is_active = TRUE
                GROUP BY 
                    p.id,
                    p.item_name,
                    p.generic_name,
                    p.strength,
                    p.form,
                    p.is_prescription_only,
                    p.sku,
                    p.selling_price,
                    p.price_usd,
                    p.cost_price,
                    p.quantity,
                    p.is_active,
                    p.category_id,
                    c.category_name
                ORDER BY c.category_name, p.item_name";
        
        try {
            $stmt = $this->pdo->query($sql);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Get All products Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Retrieves a single product by its ID or SKU.
     * @param string|int $identifier The Product ID or SKU.
     * @return array|bool Product data on success, false on failure.
     */
    public function getProductById($identifier) {
        $sql = "SELECT id, item_name, sku, cost_price, selling_price, quantity 
                FROM products 
                WHERE id = :identifier OR sku = :identifier";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['identifier' => $identifier]);
            return $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Get Product Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Creates a new product entry using the current schema.
     * @param array $data Product data including item_name, sku, selling_price, cost_price, quantity, category_id, is_active.
     * @return int|false The ID of the newly created product or false on failure.
     */
    public function createProduct(array $data) {
        $sql = "INSERT INTO products (item_name, sku, selling_price, cost_price, quantity, category_id, is_active)
                VALUES (:item_name, :sku, :selling_price, :cost_price, :quantity, :category_id, :is_active)";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'item_name'     => $data['item_name'],
                'sku'           => $data['sku'] ?? null,
                'selling_price' => $data['selling_price'],
                'cost_price'    => $data['cost_price'],
                'quantity'      => $data['quantity'],
                'category_id'   => $data['category_id'],
                'is_active'     => $data['is_active'] ?? 1 // Default to active
            ]);
            return $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log("Product Creation Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Updates the stock quantity of a product. 
     * Handles sales (negative change) and restock (positive change).
     *
     * @param int $productId The ID of the product.
     * @param int $quantityChange The amount to add (positive) or subtract (negative).
     * @return bool True on success, false on failure or insufficient stock.
     */
    public function updateStock(int $productId, int $quantityChange): bool {
        // CRITICAL STOCK CHECK: Only perform if the change is a negative value (a sale)
        if ($quantityChange < 0) {
            // Fetch the current stock using 'quantity' column name
            $check_query = "SELECT quantity FROM " . $this->table_name . " WHERE id = :id LIMIT 0,1";
            $check_stmt = $this->pdo->prepare($check_query);
            $check_stmt->bindParam(':id', $productId);
            $check_stmt->execute();
            $row = $check_stmt->fetch(PDO::FETCH_ASSOC);

            // Check if current quantity + the negative quantityChange would result in stock below zero.
            if ($row && $row['quantity'] + $quantityChange < 0) {
                error_log("Stock Update Error: Insufficient stock for product ID $productId. Available: {$row['quantity']}, Requested decrement: " . abs($quantityChange));
                return false; 
            }
        }

        // Proceed with the update: quantity = quantity + :change (works for both positive and negative :change)
        $query = "UPDATE " . $this->table_name . "
                  SET quantity = quantity + :change
                  WHERE id = :id";

        try {
            $stmt = $this->pdo->prepare($query);
            
            // Bind parameters
            $stmt->bindParam(':change', $quantityChange, PDO::PARAM_INT);
            $stmt->bindParam(':id', $productId, PDO::PARAM_INT);

            if ($stmt->execute()) {
                return true;
            }

            error_log("Failed to update stock for product ID $productId. PDO Error: " . json_encode($stmt->errorInfo()));
            return false;
        } catch (PDOException $e) {
             error_log("Stock Update Error: " . $e->getMessage());
             return false;
        }
    }
    
    /**
     * Fetches all categories for use in forms.
     * @return array Array of categories.
     */
    public function getAllcategories() {
        $sql = "SELECT id, category_name FROM categories ORDER BY category_name ASC";
        try {
            $stmt = $this->pdo->query($sql);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Category Fetch Error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Updates an existing product's details.
     * @param int $productId The ID of the product to update.
     * @param array $data The updated product data.
     * @return bool True on success, false on failure.
     */
    public function updateProduct(int $productId, array $data): bool {
        $sql = "UPDATE products SET 
                    item_name = :item_name,
                    sku = :sku,
                    selling_price = :selling_price,
                    cost_price = :cost_price,
                    quantity = :quantity,
                    category_id = :category_id,
                    is_active = :is_active
                WHERE id = :id";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'id'            => $productId,
                'item_name'     => $data['item_name'],
                'sku'           => $data['sku'] ?: null,
                'selling_price' => $data['selling_price'],
                'cost_price'    => $data['cost_price'],
                'quantity'      => $data['quantity'],
                'category_id'   => $data['category_id'],
                'is_active'     => $data['is_active']
            ]);
        } catch (PDOException $e) {
            error_log("Product Update Error: " . $e->getMessage());
            return false;
        }
    }

/**
     * Deletes a product permanently from the database.
     * @param int $productId The ID of the product to delete.
     * @return bool True on success, false on failure.
     */
    public function deleteProduct(int $productId): bool {
        $sql = "DELETE FROM products WHERE id = :id";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $productId]);
        } catch (PDOException $e) {
            // Log the error for debugging purposes
            error_log("Product Delete Error: " . $e->getMessage());
            return false;
        }
    }

    // --- CATEGORY READ OPERATIONS ---

    /**
     * Retrieves a single category by ID.
     * @param int $categoryId The ID of the category.
     * @return array|bool Category data on success, false on failure.
     */
    public function getCategoryById(int $categoryId): array|bool {
        $sql = "SELECT id, category_name FROM categories WHERE id = :id";
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $categoryId]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log("Get Category By ID Error: " . $e->getMessage());
            return false;
        }
    }

    // --- CATEGORY WRITE OPERATIONS ---

    /**
     * Creates a new category.
     * @param string $categoryName The name of the new category.
     * @return int|bool The ID of the new category, or false on failure.
     */
    public function createCategory(string $categoryName): int|bool {
        $sql = "INSERT INTO categories (category_name) VALUES (:category_name)";
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['category_name' => $categoryName]);
            return $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log("Category Create Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Updates an existing category's name.
     * @param int $categoryId The ID of the category to update.
     * @param string $categoryName The new name.
     * @return bool True on success, false on failure.
     */
    public function updateCategory(int $categoryId, string $categoryName): bool {
        $sql = "UPDATE categories SET category_name = :category_name WHERE id = :id";
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute([
                'id' => $categoryId,
                'category_name' => $categoryName
            ]);
        } catch (PDOException $e) {
            error_log("Category Update Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Deletes a category permanently from the database.
     * NOTE: This will likely fail due to foreign key constraints if products are linked.
     * @param int $categoryId The ID of the category to delete.
     * @return bool True on success, false on failure.
     */
    public function deleteCategory(int $categoryId): bool {
        $sql = "DELETE FROM categories WHERE id = :id";
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $categoryId]);
        } catch (PDOException $e) {
            error_log("Category Delete Error: " . $e->getMessage());
            return false;
        }
    }
    
}
