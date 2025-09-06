<?php
// api.php - API REST pour NeuroToDo avec authentification
session_start();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Gestion des requêtes OPTIONS pour CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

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

// Classe principale de l'API
class NeuroTodoAPI {
    private $db;
    private $user_id;

    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
        
        // Vérifier l'authentification
        if (!$this->checkAuthentication()) {
            $this->response(['error' => 'Non authentifié', 'redirect' => '/login.html'], 401);
            exit();
        }
    }
    
    // Vérifier que l'utilisateur est connecté
    private function checkAuthentication() {
        // Vérifier la session
        if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
            return false;
        }
        
        // Vérifier le timeout de session (1 heure)
        if (isset($_SESSION['login_time']) && (time() - $_SESSION['login_time'] > 3600)) {
            session_destroy();
            return false;
        }
        
        // Récupérer l'ID utilisateur de la session
        if (isset($_SESSION['user_id'])) {
            $this->user_id = $_SESSION['user_id'];
            // Rafraîchir le timeout
            $_SESSION['login_time'] = time();
            return true;
        }
        
        return false;
    }

    // Router principal
    public function handleRequest() {
        $method = $_SERVER['REQUEST_METHOD'];
        $request = isset($_GET['request']) ? $_GET['request'] : '';
        $request_parts = explode('/', $request);
        $endpoint = $request_parts[0];

        switch($endpoint) {
            case 'tasks':
                $this->handleTasks($method, $request_parts);
                break;
            case 'daily':
                $this->handleDailyTasks($method, $request_parts);
                break;
            case 'stats':
                $this->handleStats($method, $request_parts);
                break;
            case 'batch':
                $this->handleBatching($method, $request_parts);
                break;
            case 'session':
                $this->handleSession($method, $request_parts);
                break;
            case 'ritual':
                $this->handleRitual($method, $request_parts);
                break;
            case 'energy':
                $this->handleEnergy($method, $request_parts);
                break;
            case 'user':
                $this->handleUser($method, $request_parts);
                break;
            default:
                $this->response(['error' => 'Invalid endpoint'], 404);
        }
    }
    
    // Obtenir les informations de l'utilisateur connecté
    private function handleUser($method, $request_parts) {
        if ($method === 'GET') {
            $query = "SELECT id, email, username, energy_level, created_at 
                      FROM users WHERE id = :user_id";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':user_id', $this->user_id);
            $stmt->execute();
            
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            unset($user['password_hash']); // Ne jamais renvoyer le hash
            
            $this->response($user);
        }
    }

    // Gestion des tâches (avec user_id de la session)
    private function handleTasks($method, $request_parts) {
        switch($method) {
            case 'GET':
                $this->getTasks();
                break;
            case 'POST':
                $this->createTask();
                break;
            case 'PUT':
                if (isset($request_parts[1])) {
                    $this->updateTask($request_parts[1]);
                }
                break;
            case 'DELETE':
                if (isset($request_parts[1])) {
                    $this->deleteTask($request_parts[1]);
                }
                break;
        }
    }

    // Récupérer toutes les tâches de l'utilisateur connecté
    private function getTasks() {
        $query = "SELECT * FROM tasks 
                  WHERE user_id = :user_id 
                  AND is_deleted = FALSE 
                  AND is_completed = FALSE 
                  ORDER BY created_at DESC";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $this->user_id);
        $stmt->execute();
        
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $this->response($tasks);
    }

    // Créer une nouvelle tâche pour l'utilisateur connecté
    private function createTask() {
        $data = json_decode(file_get_contents("php://input"), true);
        
        // Calcul des scores (simulation de l'IA)
        $scores = $this->calculateTaskScores($data['text']);
        
        $query = "INSERT INTO tasks 
                  (user_id, task_text, category, score_total, score_impact, 
                   score_urgence, score_facilite, estimated_time) 
                  VALUES 
                  (:user_id, :task_text, :category, :score_total, :score_impact, 
                   :score_urgence, :score_facilite, :estimated_time)";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $this->user_id);
        $stmt->bindParam(':task_text', $data['text']);
        $stmt->bindParam(':category', $scores['category']);
        $stmt->bindParam(':score_total', $scores['total']);
        $stmt->bindParam(':score_impact', $scores['impact']);
        $stmt->bindParam(':score_urgence', $scores['urgence']);
        $stmt->bindParam(':score_facilite', $scores['facilite']);
        $stmt->bindParam(':estimated_time', $scores['estimated_time']);
        
        if ($stmt->execute()) {
            $task_id = $this->db->lastInsertId();
            $this->response(['id' => $task_id, 'message' => 'Task created successfully']);
        } else {
            $this->response(['error' => 'Failed to create task'], 500);
        }
    }

    // Calculer les scores d'une tâche
    private function calculateTaskScores($text) {
        $text_lower = strtolower($text);
        
        // Score d'impact
        $impact_keywords = ['important', 'projet', 'stratégie', 'présentation', 'rapport', 'client'];
        $impact = 50;
        foreach ($impact_keywords as $keyword) {
            if (strpos($text_lower, $keyword) !== false) {
                $impact += 10;
            }
        }
        $impact = min(100, $impact);
        
        // Score d'urgence
        $urgency_keywords = ['urgent', 'aujourd\'hui', 'maintenant', 'deadline', 'asap'];
        $urgence = 30;
        foreach ($urgency_keywords as $keyword) {
            if (strpos($text_lower, $keyword) !== false) {
                $urgence += 15;
            }
        }
        $urgence = min(100, $urgence);
        
        // Score de facilité
        $easy_keywords = ['simple', 'rapide', 'email', 'appel', 'message'];
        $facilite = 40;
        foreach ($easy_keywords as $keyword) {
            if (strpos($text_lower, $keyword) !== false) {
                $facilite += 12;
            }
        }
        $facilite = min(100, $facilite);
        
        // Score total
        $total = round($impact * 0.4 + $urgence * 0.35 + $facilite * 0.25);
        
        // Catégorie
        $category = 'général';
        if (strpos($text_lower, 'email') !== false || strpos($text_lower, 'message') !== false) {
            $category = 'communication';
        } elseif (strpos($text_lower, 'rapport') !== false || strpos($text_lower, 'document') !== false) {
            $category = 'rédaction';
        } elseif (strpos($text_lower, 'appel') !== false || strpos($text_lower, 'réunion') !== false) {
            $category = 'meeting';
        } elseif (strpos($text_lower, 'recherche') !== false || strpos($text_lower, 'analyser') !== false) {
            $category = 'analyse';
        }
        
        // Temps estimé
        $estimated_time = 30;
        if (strpos($text_lower, 'rapide') !== false || strpos($text_lower, 'simple') !== false) {
            $estimated_time = 15;
        } elseif (strpos($text_lower, 'rapport') !== false || strpos($text_lower, 'présentation') !== false) {
            $estimated_time = 90;
        } elseif (strpos($text_lower, 'réunion') !== false) {
            $estimated_time = 60;
        }
        
        return [
            'total' => $total,
            'impact' => $impact,
            'urgence' => $urgence,
            'facilite' => $facilite,
            'category' => $category,
            'estimated_time' => $estimated_time
        ];
    }

    // Marquer une tâche comme complétée (vérifier qu'elle appartient à l'utilisateur)
    private function updateTask($task_id) {
        $data = json_decode(file_get_contents("php://input"), true);
        
        // Vérifier que la tâche appartient à l'utilisateur
        $check_query = "SELECT id FROM tasks WHERE id = :task_id AND user_id = :user_id";
        $check_stmt = $this->db->prepare($check_query);
        $check_stmt->bindParam(':task_id', $task_id);
        $check_stmt->bindParam(':user_id', $this->user_id);
        $check_stmt->execute();
        
        if ($check_stmt->rowCount() == 0) {
            $this->response(['error' => 'Task not found or access denied'], 404);
            return;
        }
        
        if (isset($data['completed']) && $data['completed']) {
            $query = "UPDATE tasks 
                      SET is_completed = TRUE, completed_at = NOW() 
                      WHERE id = :task_id AND user_id = :user_id";
            
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':task_id', $task_id);
            $stmt->bindParam(':user_id', $this->user_id);
            
            if ($stmt->execute()) {
                // Mettre à jour les statistiques
                $this->updateStats('complete_task');
                $this->response(['message' => 'Task completed successfully']);
            } else {
                $this->response(['error' => 'Failed to update task'], 500);
            }
        }
    }

    // Supprimer une tâche (vérifier qu'elle appartient à l'utilisateur)
    private function deleteTask($task_id) {
        // Vérifier que la tâche appartient à l'utilisateur
        $check_query = "SELECT id FROM tasks WHERE id = :task_id AND user_id = :user_id";
        $check_stmt = $this->db->prepare($check_query);
        $check_stmt->bindParam(':task_id', $task_id);
        $check_stmt->bindParam(':user_id', $this->user_id);
        $check_stmt->execute();
        
        if ($check_stmt->rowCount() == 0) {
            $this->response(['error' => 'Task not found or access denied'], 404);
            return;
        }
        
        $query = "UPDATE tasks 
                  SET is_deleted = TRUE 
                  WHERE id = :task_id AND user_id = :user_id";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':task_id', $task_id);
        $stmt->bindParam(':user_id', $this->user_id);
        
        if ($stmt->execute()) {
            $this->response(['message' => 'Task deleted successfully']);
        } else {
            $this->response(['error' => 'Failed to delete task'], 500);
        }
    }

    // Gestion des tâches quotidiennes
    private function handleDailyTasks($method, $request_parts) {
        switch($method) {
            case 'GET':
                $this->getDailyTasks();
                break;
            case 'POST':
                $this->selectDailyTasks();
                break;
        }
    }

    // Récupérer les tâches quotidiennes de l'utilisateur connecté
    private function getDailyTasks() {
        $query = "SELECT dt.*, t.task_text, t.category, t.score_total, t.estimated_time 
                  FROM daily_tasks dt 
                  LEFT JOIN tasks t ON dt.task_id = t.id 
                  WHERE dt.user_id = :user_id 
                  AND dt.selection_date = CURDATE()";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $this->user_id);
        $stmt->execute();
        
        $daily_tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $this->response($daily_tasks);
    }

    // Sélectionner automatiquement les 3 tâches quotidiennes
    private function selectDailyTasks() {
        // Récupérer les tâches non complétées de l'utilisateur
        $query = "SELECT * FROM tasks 
                  WHERE user_id = :user_id 
                  AND is_deleted = FALSE 
                  AND is_completed = FALSE";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $this->user_id);
        $stmt->execute();
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (count($tasks) < 3) {
            $this->response(['error' => 'Not enough tasks'], 400);
            return;
        }
        
        // Trier par score dans chaque catégorie
        usort($tasks, function($a, $b) {
            return $b['score_impact'] - $a['score_impact'];
        });
        $impact_task = $tasks[0];
        
        usort($tasks, function($a, $b) {
            return $b['score_urgence'] - $a['score_urgence'];
        });
        $urgence_task = $tasks[0];
        
        usort($tasks, function($a, $b) {
            return $b['score_facilite'] - $a['score_facilite'];
        });
        $facilite_task = $tasks[0];
        
        // Supprimer les anciennes sélections du jour pour cet utilisateur
        $delete_query = "DELETE FROM daily_tasks 
                        WHERE user_id = :user_id 
                        AND selection_date = CURDATE()";
        $delete_stmt = $this->db->prepare($delete_query);
        $delete_stmt->bindParam(':user_id', $this->user_id);
        $delete_stmt->execute();
        
        // Insérer les nouvelles sélections
        $insert_query = "INSERT INTO daily_tasks (user_id, task_id, task_type, selection_date) 
                        VALUES (:user_id, :task_id, :task_type, CURDATE())";
        
        $insert_stmt = $this->db->prepare($insert_query);
        
        // Impact
        $insert_stmt->execute([
            ':user_id' => $this->user_id,
            ':task_id' => $impact_task['id'],
            ':task_type' => 'impact'
        ]);
        
        // Urgence
        $insert_stmt->execute([
            ':user_id' => $this->user_id,
            ':task_id' => $urgence_task['id'],
            ':task_type' => 'urgence'
        ]);
        
        // Facilité
        $insert_stmt->execute([
            ':user_id' => $this->user_id,
            ':task_id' => $facilite_task['id'],
            ':task_type' => 'facilite'
        ]);
        
        $this->response(['message' => 'Daily tasks selected successfully']);
    }

    // Gestion des statistiques
    private function handleStats($method, $request_parts) {
        if ($method === 'GET') {
            $this->getStats();
        }
    }

    // Récupérer les statistiques de l'utilisateur connecté
    private function getStats() {
        $query = "SELECT * FROM user_stats WHERE user_id = :user_id";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $this->user_id);
        $stmt->execute();
        
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$stats) {
            // Créer les stats si elles n'existent pas
            $create_query = "INSERT INTO user_stats (user_id) VALUES (:user_id)";
            $create_stmt = $this->db->prepare($create_query);
            $create_stmt->bindParam(':user_id', $this->user_id);
            $create_stmt->execute();
            
            $stats = [
                'tasks_completed' => 0,
                'focus_time' => 0,
                'procrastination_score' => 100,
                'streak_days' => 0
            ];
        }
        
        $this->response($stats);
    }

    // Mettre à jour les statistiques
    private function updateStats($action) {
        switch($action) {
            case 'complete_task':
                $query = "UPDATE user_stats 
                         SET tasks_completed = tasks_completed + 1,
                             procrastination_score = LEAST(100, procrastination_score + 10),
                             last_activity_date = CURDATE()
                         WHERE user_id = :user_id";
                break;
            case 'add_focus_time':
                $query = "UPDATE user_stats 
                         SET focus_time = focus_time + 2,
                             procrastination_score = LEAST(100, procrastination_score + 5)
                         WHERE user_id = :user_id";
                break;
        }
        
        if (isset($query)) {
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':user_id', $this->user_id);
            $stmt->execute();
        }
    }

    // Gestion du batching
    private function handleBatching($method, $request_parts) {
        if ($method === 'POST') {
            $this->createBatches();
        } elseif ($method === 'GET') {
            $this->getBatches();
        }
    }

    // Créer des batches de tâches pour l'utilisateur connecté
    private function createBatches() {
        // Récupérer les tâches non complétées
        $query = "SELECT * FROM tasks 
                  WHERE user_id = :user_id 
                  AND is_deleted = FALSE 
                  AND is_completed = FALSE";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $this->user_id);
        $stmt->execute();
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Grouper par catégorie
        $batches = [];
        foreach ($tasks as $task) {
            $category = $task['category'];
            if (!isset($batches[$category])) {
                $batches[$category] = [];
            }
            $batches[$category][] = $task;
        }
        
        // Créer les batches dans la base de données
        foreach ($batches as $category => $batch_tasks) {
            $total_time = array_sum(array_column($batch_tasks, 'estimated_time'));
            
            $insert_batch = "INSERT INTO task_batches (user_id, batch_name, category, total_time) 
                           VALUES (:user_id, :batch_name, :category, :total_time)";
            $stmt_batch = $this->db->prepare($insert_batch);
            
            $batch_name = $this->getCategoryName($category);
            $stmt_batch->execute([
                ':user_id' => $this->user_id,
                ':batch_name' => $batch_name,
                ':category' => $category,
                ':total_time' => $total_time
            ]);
            
            $batch_id = $this->db->lastInsertId();
            
            // Lier les tâches au batch
            $position = 0;
            foreach ($batch_tasks as $task) {
                $insert_link = "INSERT INTO batch_tasks (batch_id, task_id, position) 
                              VALUES (:batch_id, :task_id, :position)";
                $stmt_link = $this->db->prepare($insert_link);
                $stmt_link->execute([
                    ':batch_id' => $batch_id,
                    ':task_id' => $task['id'],
                    ':position' => $position++
                ]);
            }
        }
        
        $this->response(['message' => 'Batches created successfully', 'batches' => $batches]);
    }

    // Obtenir le nom d'une catégorie
    private function getCategoryName($category) {
        $names = [
            'communication' => 'Bloc Communication',
            'rédaction' => 'Bloc Rédaction',
            'meeting' => 'Bloc Réunions',
            'analyse' => 'Bloc Analyse',
            'général' => 'Bloc Général'
        ];
        return isset($names[$category]) ? $names[$category] : $category;
    }

    // Récupérer les batches de l'utilisateur connecté
    private function getBatches() {
        $query = "SELECT tb.*, 
                  GROUP_CONCAT(t.task_text SEPARATOR '|||') as tasks_list
                  FROM task_batches tb
                  LEFT JOIN batch_tasks bt ON tb.id = bt.batch_id
                  LEFT JOIN tasks t ON bt.task_id = t.id
                  WHERE tb.user_id = :user_id
                  AND DATE(tb.created_at) = CURDATE()
                  GROUP BY tb.id";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $this->user_id);
        $stmt->execute();
        
        $batches = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Formatter les tâches
        foreach ($batches as &$batch) {
            if ($batch['tasks_list']) {
                $batch['tasks'] = explode('|||', $batch['tasks_list']);
            } else {
                $batch['tasks'] = [];
            }
            unset($batch['tasks_list']);
        }
        
        $this->response($batches);
    }

    // Gestion des sessions Pomodoro/Zeigarnik
    private function handleSession($method, $request_parts) {
        if ($method === 'POST') {
            $this->createSession();
        } elseif ($method === 'PUT' && isset($request_parts[1])) {
            $this->endSession($request_parts[1]);
        }
    }

    // Créer une session pour l'utilisateur connecté
    private function createSession() {
        $data = json_decode(file_get_contents("php://input"), true);
        
        // Vérifier que la tâche appartient à l'utilisateur
        $check_query = "SELECT id FROM tasks WHERE id = :task_id AND user_id = :user_id";
        $check_stmt = $this->db->prepare($check_query);
        $check_stmt->bindParam(':task_id', $data['task_id']);
        $check_stmt->bindParam(':user_id', $this->user_id);
        $check_stmt->execute();
        
        if ($check_stmt->rowCount() == 0) {
            $this->response(['error' => 'Task not found or access denied'], 404);
            return;
        }
        
        $query = "INSERT INTO pomodoro_sessions (user_id, task_id, duration_seconds) 
                  VALUES (:user_id, :task_id, :duration)";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute([
            ':user_id' => $this->user_id,
            ':task_id' => $data['task_id'],
            ':duration' => $data['duration'] ?? 120
        ]);
        
        $session_id = $this->db->lastInsertId();
        $this->response(['session_id' => $session_id]);
    }

    // Terminer une session
    private function endSession($session_id) {
        // Vérifier que la session appartient à l'utilisateur
        $check_query = "SELECT id FROM pomodoro_sessions WHERE id = :session_id AND user_id = :user_id";
        $check_stmt = $this->db->prepare($check_query);
        $check_stmt->bindParam(':session_id', $session_id);
        $check_stmt->bindParam(':user_id', $this->user_id);
        $check_stmt->execute();
        
        if ($check_stmt->rowCount() == 0) {
            $this->response(['error' => 'Session not found or access denied'], 404);
            return;
        }
        
        $query = "UPDATE pomodoro_sessions 
                  SET completed = TRUE, ended_at = NOW() 
                  WHERE id = :session_id AND user_id = :user_id";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute([
            ':session_id' => $session_id,
            ':user_id' => $this->user_id
        ]);
        
        // Mettre à jour les stats
        $this->updateStats('add_focus_time');
        
        $this->response(['message' => 'Session completed']);
    }

    // Gestion des rituels
    private function handleRitual($method, $request_parts) {
        if ($method === 'POST') {
            $data = json_decode(file_get_contents("php://input"), true);
            
            $query = "INSERT INTO ritual_activations (user_id, ritual_type) 
                      VALUES (:user_id, :ritual_type)";
            
            $stmt = $this->db->prepare($query);
            $stmt->execute([
                ':user_id' => $this->user_id,
                ':ritual_type' => $data['ritual_type']
            ]);
            
            $this->response(['message' => 'Ritual activated']);
        }
    }

    // Gestion de l'énergie
    private function handleEnergy($method, $request_parts) {
        if ($method === 'GET') {
            $query = "SELECT energy_level FROM users WHERE id = :user_id";
            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':user_id', $this->user_id);
            $stmt->execute();
            
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->response(['energy_level' => $result['energy_level'] ?? 85]);
            
        } elseif ($method === 'PUT') {
            $data = json_decode(file_get_contents("php://input"), true);
            
            $query = "UPDATE users SET energy_level = :energy WHERE id = :user_id";
            $stmt = $this->db->prepare($query);
            $stmt->execute([
                ':energy' => $data['energy_level'],
                ':user_id' => $this->user_id
            ]);
            
            $this->response(['message' => 'Energy updated']);
        }
    }

    // Envoyer la réponse
    private function response($data, $status = 200) {
        http_response_code($status);
        echo json_encode($data);
        exit();
    }
}

// Lancer l'API
$api = new NeuroTodoAPI();
$api->handleRequest();
?>