<?php
/**
 * QuickPOS User Model (class.User.php)
 * Handles all CRUD operations and authentication for the 'users' table.
 */

class User {
    private $pdo;

    public function __construct(PDO $pdo) {
        $this->pdo = $pdo;
    }

    /**
     * Authenticates a user based on email and password.
     * @param string $email
     * @param string $password
     * @return array|bool User data on success, false on failure.
     */
    public function authenticate(string $email, string $password) {
        $sql = "SELECT id, firstname, lastname, password, role FROM users WHERE email = :email";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                // Remove the hash before returning the user data
                unset($user['password']);
                return $user; // Authentication successful
            }
            return false; // Authentication failed
        } catch (PDOException $e) {
            error_log("User Authentication Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Gets user data by ID.
     * @param int $id
     * @return array|bool User data on success, false on failure.
     */
    public function getUserById(int $id) {
        $sql = "SELECT id, firstname, lastname, email, phone, role, address FROM users WHERE id = :id";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            return $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Get User By ID Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fetches all user records from the database.
     * @return array An array of all users, or an empty array on failure/no users found.
     */
    public function getAllusers(): array {
        $sql = "SELECT id, firstname, lastname, email, role, phone FROM users ORDER BY id ASC";
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Fetch All users Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Registers a new user (primarily for Admin or Client roles).
     * @param array $data Associative array of user data (e.g., ['firstname' => '...', 'password' => '...', 'role' => '...'])
     * @return int|bool The ID of the newly inserted user or false on failure.
     */
    public function createUser(array $data) {
        // Hashing the password is essential before inserting!
        $hashed_password = password_hash($data['password'], PASSWORD_DEFAULT);
        
        $sql = "INSERT INTO users (firstname, lastname, email, password, phone, role, address) 
                VALUES (:fname, :lname, :email, :pass, :phone, :role, :address)";
        
        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([
                'fname'   => $data['firstname'],
                'lname'   => $data['lastname'],
                'email'   => $data['email'],
                'pass'    => $hashed_password,
                'phone'   => $data['phone'] ?? null,
                'role'    => $data['role'],
                'address' => $data['address'] ?? null
            ]);
            return $this->pdo->lastInsertId();
        } catch (PDOException $e) {
            error_log("User Creation Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Updates an existing user's details.
     * Note: This function allows updating all fields except the password. 
     * A separate function should be used for password change, or the password field 
     * should be handled conditionally in the calling script.
     * @param int $userId The ID of the user to update.
     * @param array $data Key-value pairs of fields to update (firstname, lastname, email, phone, role, address).
     * @param string|null $newPassword Optional new password to hash and update.
     * @return bool True on success, false on failure.
     */
    public function updateUser(int $userId, array $data, ?string $newPassword = null): bool {
        $fields = [
            'firstname' => 'firstname = :firstname',
            'lastname'  => 'lastname = :lastname',
            'email'     => 'email = :email',
            'phone'     => 'phone = :phone',
            'role'      => 'role = :role',
            'address'   => 'address = :address'
        ];
        
        $setClauses = [];
        $params = ['id' => $userId];

        foreach ($fields as $key => $clause) {
            if (isset($data[$key])) {
                $setClauses[] = $clause;
                $params[$key] = $data[$key];
            }
        }

        if ($newPassword !== null && trim($newPassword) !== '') {
            $hashed_password = password_hash($newPassword, PASSWORD_DEFAULT);
            $setClauses[] = 'password = :password';
            $params['password'] = $hashed_password;
        }
        
        if (empty($setClauses)) {
            // Nothing to update
            return true;
        }

        $sql = "UPDATE users SET " . implode(', ', $setClauses) . " WHERE id = :id";

        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("User Update Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Deletes a user record from the database by ID.
     * @param int $userId The ID of the user to delete.
     * @return bool True on success, false on failure.
     */
    public function deleteUser(int $userId): bool {
        $sql = "DELETE FROM users WHERE id = :id";
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $userId]);
        } catch (PDOException $e) {
            error_log("User Deletion Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Disables a user's access by setting their role to 'disabled'.
     * This fulfills the request to "unset role as a way to deny access" without deleting the user.
     * @param int $userId The ID of the user to disable.
     * @return bool True on success, false on failure.
     */
    public function disableUser(int $userId): bool {
        $sql = "UPDATE users SET role = 'disabled' WHERE id = :id";
        try {
            $stmt = $this->pdo->prepare($sql);
            return $stmt->execute(['id' => $userId]);
        } catch (PDOException $e) {
            error_log("User Disabling Error: " . $e->getMessage());
            return false;
        }
    }

}