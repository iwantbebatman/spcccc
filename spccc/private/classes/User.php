<?php
/**
 * User Class
 * Handles user-related operations
 * 
 * USAGE:
 * $user = new User($conn);
 * $user->authenticate($username, $password);
 */

class User {
    private $conn;
    private $table = 'users';
    
    public $user_id;
    public $username;
    public $email;
    public $first_name;
    public $last_name;
    public $role;
    public $status;
    
    public function __construct($db) {
        $this->conn = $db;
    }
    
    /**
     * Authenticate user with username and password
     * 
     * @param string $username
     * @param string $password
     * @return bool
     */
    public function authenticate($username, $password) {
        try {
            $query = "SELECT u.user_id, u.username, u.email, u.password_hash, 
                             u.first_name, u.last_name, u.status, r.role_name
                      FROM {$this->table} u
                      LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                      LEFT JOIN roles r ON ur.role_id = r.role_id
                      WHERE u.username = :username AND u.status = 'active'
                      LIMIT 1";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':username', $username);
            $stmt->execute();
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($result && password_verify($password, $result['password_hash'])) {
                $this->user_id = $result['user_id'];
                $this->username = $result['username'];
                $this->email = $result['email'];
                $this->first_name = $result['first_name'];
                $this->last_name = $result['last_name'];
                $this->role = $result['role_name'];
                $this->status = $result['status'];
                return true;
            }
            return false;
        } catch (Exception $e) {
            error_log('Auth Error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get user by ID
     * 
     * @param int $user_id
     * @return array|null
     */
    public function getUserById($user_id) {
        try {
            $query = "SELECT u.*, r.role_name
                      FROM {$this->table} u
                      LEFT JOIN user_roles ur ON u.user_id = ur.user_id
                      LEFT JOIN roles r ON ur.role_id = r.role_id
                      WHERE u.user_id = :user_id";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':user_id', $user_id);
            $stmt->execute();
            
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log('Get User Error: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Check if username exists
     * 
     * @param string $username
     * @return bool
     */
    public function usernameExists($username) {
        try {
            $query = "SELECT user_id FROM {$this->table} WHERE username = :username";
            $stmt = $this->conn->prepare($query);
            $stmt->bindParam(':username', $username);
            $stmt->execute();
            
            return $stmt->rowCount() > 0;
        } catch (Exception $e) {
            error_log('Username Check Error: ' . $e->getMessage());
            return false;
        }
    }
}
