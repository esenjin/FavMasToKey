<?php
/**
 * FavMasToKey - Configuration
 */

// Empêcher l'accès direct au fichier
if (!defined('FAVMASTOKEY')) {
    die('Accès direct interdit');
}

// Environnement (development ou production)
define('ENVIRONMENT', 'development');

// Gestion des erreurs selon l'environnement
if (ENVIRONMENT === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    
    // Activer la journalisation pour le débogage
    ini_set('log_errors', 1);
    ini_set('error_log', __DIR__ . '/../debug.log');
} else {
    error_reporting(0);
    ini_set('display_errors', 0);
}

// Configuration de l'application
$config = [
    // Informations de l'application 
    'app_name' => 'FavMasToKey',
    'app_description' => 'Outil de transfert des favoris de Mastodon vers Misskey',
    'app_version' => '0.3.0', // Mise à jour de la version pour la nouvelle méthode d'authentification
    
    // URL de base - Utilisée pour les liens dans l'application
    'app_url' => 'https://concepts.esenjin.xyz/favmastokey', // Remplacez par l'URL exacte de votre application
    
    // Paramètres Misskey API
    'misskey_api_endpoint' => '/api/notes/favorites/create',
    
    // Paramètres pour le traitement
    'batch_size' => 10,    // Nombre de favoris à traiter en une fois
    'timeout' => 30,       // Timeout des requêtes en secondes
    'max_retries' => 3,    // Nombre maximal de tentatives par favori
    'delay_between_requests' => 500 // Délai entre les requêtes en millisecondes (pour éviter le rate limiting)
];

// Fichier de stockage des données d'application - Plus utilisé pour OAuth mais conservé pour compatibilité
$app_data_file = __DIR__ . '/app_data.php';

// Charger ou créer le fichier de données d'application
if (file_exists($app_data_file)) {
    include $app_data_file;
} else {
    // Structure initiale pour les données d'application
    $app_data = [
        'instances' => []
    ];
    
    // Créer le fichier avec une structure protégée
    $app_data_content = "<?php\n// Généré automatiquement - Ne pas modifier manuellement\nif (!defined('FAVMASTOKEY')) { die('Accès direct interdit'); }\n\$app_data = " . var_export($app_data, true) . ";\n?>";
    file_put_contents($app_data_file, $app_data_content);
}

/**
 * Sauvegarde les données d'application
 */
function save_app_data() {
    global $app_data, $app_data_file;
    
    $app_data_content = "<?php\n// Généré automatiquement - Ne pas modifier manuellement\nif (!defined('FAVMASTOKEY')) { die('Accès direct interdit'); }\n\$app_data = " . var_export($app_data, true) . ";\n?>";
    file_put_contents($app_data_file, $app_data_content);
}

// Session
session_start();

/**
 * Affiche ou journalise des informations de débogage
 *
 * @param mixed $data Les données à déboguer
 * @param string $title Titre optionnel pour faciliter l'identification des logs
 * @param bool $log_to_file Journaliser dans un fichier plutôt que d'afficher
 */
function debug($data, $title = '', $log_to_file = false) {
    if (ENVIRONMENT === 'development') {
        $output = '';
        
        if (!empty($title)) {
            $output .= "=== {$title} ===\n";
        }
        
        if (is_array($data) || is_object($data)) {
            $output .= print_r($data, true);
        } else {
            $output .= $data;
        }
        
        if ($log_to_file) {
            error_log($output);
        } else {
            echo '<pre style="background:#111; color:#eee; padding:10px; border-radius:5px; overflow:auto; max-height:500px;">';
            echo htmlspecialchars($output);
            echo '</pre>';
        }
    }
}