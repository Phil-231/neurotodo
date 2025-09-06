<?php
// auth.php - Système d'authentification complet pour NeuroToDo
session_start();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Configuration de la base de données
class Database {
    private $host = "ey2f55.myd.infomaniak.com";
    private $db_name = "ey2f55_neurotodo";
    private $username = "ey2f55_lesne"; // 
    private $password = "Lccr231!"; // 
    public $conn;

    public function getConnection() {
        $this->conn = null;
        try {
            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4",
                $this->username,
                $this->password
            );
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch(PDOException $exception) {
            echo json_encode(["error" => "Connection error: " . $exception->getMessage()]);
            exit();
        }
        return $this->conn;
    }
}

class Auth {
    private $db;
    
    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
    }
    
    // Inscription d'un nouvel utilisateur
    public function register($email, $password, $username = null) {
        // Validation de l'email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Email invalide'];
        }
        
        // Validation du mot de passe (minimum 8 caractères)
        if (strlen($password) < 8) {
            return ['success' => false, 'message' => 'Le mot de passe doit contenir au moins 8 caractères'];
        }
        
        // Vérifier si l'email existe déjà
        $check_query = "SELECT id FROM users WHERE email = :email";
        $check_stmt = $this->db->prepare($check_query);
        $check_stmt->bindParam(':email', $email);
        $check_stmt->execute();
        
        if ($check_stmt->rowCount() > 0) {
            return ['success' => false, 'message' => 'Cet email est déjà utilisé'];
        }
        
        // Hasher le mot de passe
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        
        // Insérer le nouvel utilisateur
        $insert_query = "INSERT INTO users (email, password_hash, username, created_at) 
                        VALUES (:email, :password_hash, :username, NOW())";
        $insert_stmt = $this->db->prepare($insert_query);
        $insert_stmt->bindParam(':email', $email);
        $insert_stmt->bindParam(':password_hash', $password_hash);
        $insert_stmt->bindParam(':username', $username);
        
        if ($insert_stmt->execute()) {
            $user_id = $this->db->lastInsertId();
            
            // Créer les statistiques initiales pour l'utilisateur
            $stats_query = "INSERT INTO user_stats (user_id, created_at) VALUES (:user_id, NOW())";
            $stats_stmt = $this->db->prepare($stats_query);
            $stats_stmt->bindParam(':user_id', $user_id);
            $stats_stmt->execute();
            
            return [
                'success' => true, 
                'message' => 'Inscription réussie',
                'user_id' => $user_id
            ];
        } else {
            return ['success' => false, 'message' => 'Erreur lors de l\'inscription'];
        }
    }
    
    // Connexion d'un utilisateur
    public function login($email, $password) {
        // Récupérer l'utilisateur
        $query = "SELECT id, email, password_hash, username, energy_level 
                  FROM users WHERE email = :email";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        if ($stmt->rowCount() == 0) {
            return ['success' => false, 'message' => 'Email ou mot de passe incorrect'];
        }
        
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Vérifier le mot de passe
        if (!password_verify($password, $user['password_hash'])) {
            return ['success' => false, 'message' => 'Email ou mot de passe incorrect'];
        }
        
        // Mettre à jour la date de dernière connexion
        $update_query = "UPDATE users SET last_login = NOW() WHERE id = :id";
        $update_stmt = $this->db->prepare($update_query);
        $update_stmt->bindParam(':id', $user['id']);
        $update_stmt->execute();
        
        // Créer la session
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_name'] = $user['username'] ?? $user['email'];
        $_SESSION['logged_in'] = true;
        $_SESSION['login_time'] = time();
        
        // Générer un token de session sécurisé
        $session_token = bin2hex(random_bytes(32));
        $_SESSION['session_token'] = $session_token;
        
        return [
            'success' => true,
            'message' => 'Connexion réussie',
            'user' => [
                'id' => $user['id'],
                'email' => $user['email'],
                'username' => $user['username'],
                'energy_level' => $user['energy_level'],
                'session_token' => $session_token
            ]
        ];
    }
    
    // Déconnexion
    public function logout() {
        // Détruire la session
        session_destroy();
        
        // Supprimer les cookies de session
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time()-3600, '/');
        }
        
        return ['success' => true, 'message' => 'Déconnexion réussie'];
    }
    
    // Vérifier si l'utilisateur est connecté
    public function checkAuth() {
        if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
            return ['authenticated' => false];
        }
        
        // Vérifier le timeout de session (1 heure)
        if (time() - $_SESSION['login_time'] > 3600) {
            $this->logout();
            return ['authenticated' => false, 'message' => 'Session expirée'];
        }
        
        // Rafraîchir le temps de session
        $_SESSION['login_time'] = time();
        
        return [
            'authenticated' => true,
            'user' => [
                'id' => $_SESSION['user_id'],
                'email' => $_SESSION['user_email'],
                'username' => $_SESSION['user_name']
            ]
        ];
    }
    
    // Changer le mot de passe
    public function changePassword($user_id, $old_password, $new_password) {
        // Récupérer le mot de passe actuel
        $query = "SELECT password_hash FROM users WHERE id = :id";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':id', $user_id);
        $stmt->execute();
        
        if ($stmt->rowCount() == 0) {
            return ['success' => false, 'message' => 'Utilisateur non trouvé'];
        }
        
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Vérifier l'ancien mot de passe
        if (!password_verify($old_password, $user['password_hash'])) {
            return ['success' => false, 'message' => 'Ancien mot de passe incorrect'];
        }
        
        // Validation du nouveau mot de passe
        if (strlen($new_password) < 8) {
            return ['success' => false, 'message' => 'Le nouveau mot de passe doit contenir au moins 8 caractères'];
        }
        
        // Hasher et mettre à jour
        $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
        
        $update_query = "UPDATE users SET password_hash = :hash WHERE id = :id";
        $update_stmt = $this->db->prepare($update_query);
        $update_stmt->bindParam(':hash', $new_hash);
        $update_stmt->bindParam(':id', $user_id);
        
        if ($update_stmt->execute()) {
            return ['success' => true, 'message' => 'Mot de passe modifié avec succès'];
        } else {
            return ['success' => false, 'message' => 'Erreur lors de la modification'];
        }
    }
    
    // Réinitialisation du mot de passe (génère un token)
    public function requestPasswordReset($email) {
        // Vérifier que l'email existe
        $query = "SELECT id FROM users WHERE email = :email";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        if ($stmt->rowCount() == 0) {
            // Ne pas révéler si l'email existe ou non (sécurité)
            return ['success' => true, 'message' => 'Si cet email existe, un lien de réinitialisation a été envoyé'];
        }
        
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        // Générer un token de réinitialisation
        $reset_token = bin2hex(random_bytes(32));
        $token_expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));
        
        // Stocker le token (vous devriez créer une table password_resets)
        // Pour l'instant, on le retourne juste (à améliorer en production)
        
        return [
            'success' => true,
            'message' => 'Token de réinitialisation généré',
            'reset_token' => $reset_token // En production, l'envoyer par email
        ];
    }
}

// Router pour les actions d'authentification
$auth = new Auth();
$action = isset($_GET['action']) ? $_GET['action'] : '';
$data = json_decode(file_get_contents("php://input"), true);

switch($action) {
    case 'register':
        if (!isset($data['email']) || !isset($data['password'])) {
            echo json_encode(['success' => false, 'message' => 'Email et mot de passe requis']);
            break;
        }
        $result = $auth->register(
            $data['email'], 
            $data['password'], 
            $data['username'] ?? null
        );
        echo json_encode($result);
        break;
        
    case 'login':
        if (!isset($data['email']) || !isset($data['password'])) {
            echo json_encode(['success' => false, 'message' => 'Email et mot de passe requis']);
            break;
        }
        $result = $auth->login($data['email'], $data['password']);
        echo json_encode($result);
        break;
        
    case 'logout':
        $result = $auth->logout();
        echo json_encode($result);
        break;
        
    case 'check':
        $result = $auth->checkAuth();
        echo json_encode($result);
        break;
        
    case 'change-password':
        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['success' => false, 'message' => 'Non authentifié']);
            break;
        }
        $result = $auth->changePassword(
            $_SESSION['user_id'],
            $data['old_password'],
            $data['new_password']
        );
        echo json_encode($result);
        break;
        
    case 'reset-password':
        $result = $auth->requestPasswordReset($data['email']);
        echo json_encode($result);
        break;
        
    default:
        echo json_encode(['error' => 'Action non reconnue']);
}
?>