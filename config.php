# config.php - Fichier de configuration séparé (plus sécurisé)

<?php
// config.php - Configuration de la base de données

// Configuration pour l'environnement de production
define('DB_HOST', 'localhost');
define('DB_NAME', 'neurotodo_db');
define('DB_USER', 'your_db_username'); // À remplacer
define('DB_PASS', 'your_db_password'); // À remplacer
define('DB_CHARSET', 'utf8mb4');

// Configuration pour l'environnement de développement
// define('DB_HOST', 'localhost');
// define('DB_NAME', 'neurotodo_dev');
// define('DB_USER', 'root');
// define('DB_PASS', '');

// Autres configurations
define('TIMEZONE', 'Europe/Paris');
define('DEBUG_MODE', false); // Mettre à true en développement

// Sécurité
define('SESSION_LIFETIME', 3600); // 1 heure
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_TIME', 900); // 15 minutes

// Clé secrète pour les tokens (changez cette valeur !)
define('SECRET_KEY', 'votre_cle_secrete_tres_complexe_ici_' . uniqid());

// Configuration CORS (ajustez selon vos besoins)
define('ALLOWED_ORIGINS', [
    'http://localhost',
    'https://votre-domaine.com'
]);

// Initialisation
date_default_timezone_set(TIMEZONE);

if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}
?>