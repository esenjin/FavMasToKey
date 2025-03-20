<?php
/**
 * FavMasToKey - Fonctions utilitaires
 */

// Empêcher l'accès direct au fichier
if (!defined('FAVMASTOKEY')) {
    die('Accès direct interdit');
}

/**
 * Valide un fichier JSON de favoris Mastodon
 * 
 * @param string $file_path Chemin vers le fichier JSON
 * @return array|bool Tableau contenant les données du fichier ou false en cas d'erreur
 */
function validate_mastodon_json($file_path) {
    // Vérifier si le fichier existe
    if (!file_exists($file_path)) {
        return [
            'success' => false,
            'message' => 'Le fichier n\'existe pas.'
        ];
    }

    // Lire le contenu du fichier
    $content = file_get_contents($file_path);
    if (!$content) {
        return [
            'success' => false,
            'message' => 'Impossible de lire le contenu du fichier.'
        ];
    }

    // Décoder le JSON
    $json = json_decode($content, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return [
            'success' => false,
            'message' => 'Le fichier n\'est pas un JSON valide: ' . json_last_error_msg()
        ];
    }

    // Vérifier la structure du fichier
    if (!isset($json['@context']) || !isset($json['type']) || !isset($json['orderedItems'])) {
        return [
            'success' => false,
            'message' => 'Le format du fichier JSON n\'est pas celui attendu pour un export de favoris Mastodon.'
        ];
    }

    // Vérifier que orderedItems est un tableau
    if (!is_array($json['orderedItems'])) {
        return [
            'success' => false,
            'message' => 'Le format des favoris dans le fichier est invalide.'
        ];
    }

    // Tout est OK
    return [
        'success' => true,
        'data' => $json,
        'count' => count($json['orderedItems'])
    ];
}

/**
 * Extrait les identifiants de publications à partir des URLs Mastodon
 * 
 * @param array $urls Tableau d'URLs Mastodon
 * @return array Tableau d'identifiants extraits
 */
function extract_toot_ids($urls) {
    $ids = [];
    
    foreach ($urls as $url) {
        // Format attendu: https://instance.tld/users/username/statuses/id
        $parts = explode('/', $url);
        
        // L'ID devrait être le dernier élément après "statuses"
        $id = end($parts);
        
        if (is_numeric($id)) {
            $ids[] = [
                'original_url' => $url,
                'toot_id' => $id,
                'instance' => parse_url($url, PHP_URL_HOST),
                'username' => isset($parts[count($parts) - 3]) ? $parts[count($parts) - 3] : null
            ];
        }
    }
    
    return $ids;
}

/**
 * Effectue une requête cURL vers l'API Misskey
 * 
 * @param string $instance Instance Misskey (ex: misskey.io)
 * @param string $endpoint Point d'accès API (ex: /api/notes/favorites/create)
 * @param array $data Données à envoyer
 * @param string $token Token d'accès OAuth
 * @return array Résultat de la requête
 */
function misskey_api_request($instance, $endpoint, $data, $token) {
    global $config;
    
    // Construire l'URL complète
    $url = "https://{$instance}{$endpoint}";
    
    // Ajouter le token d'accès aux données
    $data['i'] = $token;
    
    // Initialiser cURL
    $ch = curl_init();
    
    // Configurer la requête
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'User-Agent: FavMasToKey/' . $config['app_version']
        ],
        CURLOPT_TIMEOUT => $config['timeout'],
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    
    // Exécuter la requête
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    
    // Fermer la session cURL
    curl_close($ch);
    
    // Vérifier les erreurs
    if ($error) {
        return [
            'success' => false,
            'message' => 'Erreur cURL: ' . $error,
            'http_code' => $http_code
        ];
    }
    
    // Décoder la réponse
    $response_data = json_decode($response, true);
    
    // Vérifier si la requête a réussi
    if ($http_code >= 200 && $http_code < 300) {
        return [
            'success' => true,
            'data' => $response_data,
            'http_code' => $http_code
        ];
    } else {
        return [
            'success' => false,
            'message' => isset($response_data['error']) ? $response_data['error'] : 'Erreur API Misskey',
            'http_code' => $http_code,
            'data' => $response_data
        ];
    }
}

/**
 * Enregistre une application sur l'instance Misskey
 * 
 * @param string $instance Instance Misskey
 * @return array Résultat de l'opération contenant client_id et client_secret
 */
function register_misskey_app($instance) {
    global $config;
    
    // URL de l'API pour créer une application
    $url = "https://{$instance}/api/app/create";
    
    // Construire l'URL de callback
    $callback_url = $config['app_url'] . '/callback.php';
    
    // Données pour la création d'application
    $data = [
        'name' => $config['app_name'],
        'description' => $config['app_description'],
        'permission' => ['write:favorites'],
        'callbackUrl' => $callback_url
    ];
    
    // Initialiser cURL
    $ch = curl_init();
    
    // Configurer la requête
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'User-Agent: FavMasToKey/' . $config['app_version']
        ],
        CURLOPT_TIMEOUT => $config['timeout'],
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    
    // Exécuter la requête
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    
    // Fermer la session cURL
    curl_close($ch);
    
    // Vérifier les erreurs
    if ($error) {
        return [
            'success' => false,
            'message' => 'Erreur cURL: ' . $error,
            'http_code' => $http_code
        ];
    }
    
    // Décoder la réponse
    $response_data = json_decode($response, true);
    
    // Vérifier si la requête a réussi
    if ($http_code >= 200 && $http_code < 300 && isset($response_data['id'])) {
        return [
            'success' => true,
            'client_id' => $response_data['id'],
            'client_secret' => $response_data['secret'],
            'http_code' => $http_code
        ];
    } else {
        return [
            'success' => false,
            'message' => isset($response_data['error']) ? $response_data['error'] : 'Erreur API Misskey',
            'http_code' => $http_code,
            'data' => $response_data
        ];
    }
}

/**
 * Échange un code d'autorisation contre un token d'accès
 * 
 * @param string $instance Instance Misskey
 * @param string $code Code d'autorisation reçu du serveur OAuth
 * @param string $client_id ID de l'application
 * @param string $client_secret Secret de l'application
 * @return array Résultat de l'opération contenant le token d'accès
 */
function exchange_oauth_code($instance, $code, $client_id, $client_secret) {
    global $config;
    
    // URL pour l'échange du code
    $url = "https://{$instance}/oauth/token";
    
    // Construire l'URL de callback (doit correspondre à celle utilisée pour l'autorisation)
    $callback_url = $config['app_url'] . '/callback.php';
    
    // Données pour l'échange du code
    $data = [
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => $callback_url
    ];
    
    // Initialiser cURL
    $ch = curl_init();
    
    // Configurer la requête
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($data),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded',
            'User-Agent: FavMasToKey/' . $config['app_version']
        ],
        CURLOPT_TIMEOUT => $config['timeout'],
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    
    // Exécuter la requête
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    
    // Fermer la session cURL
    curl_close($ch);
    
    // Vérifier les erreurs
    if ($error) {
        return [
            'success' => false,
            'message' => 'Erreur cURL: ' . $error,
            'http_code' => $http_code
        ];
    }
    
    // Décoder la réponse
    $response_data = json_decode($response, true);
    
    // Vérifier si la requête a réussi et si un token est présent
    if ($http_code >= 200 && $http_code < 300 && isset($response_data['access_token'])) {
        return [
            'success' => true,
            'access_token' => $response_data['access_token'],
            'http_code' => $http_code
        ];
    } else {
        return [
            'success' => false,
            'message' => isset($response_data['error']) ? $response_data['error'] : 'Erreur lors de l\'échange du code',
            'http_code' => $http_code,
            'data' => $response_data
        ];
    }
}

/**
 * Recherche une note Mastodon sur le réseau fédéré de Misskey
 * 
 * @param string $instance Instance Misskey
 * @param string $url URL de la publication Mastodon
 * @param string $token Token d'accès
 * @return array Résultat de la recherche
 */
function search_federated_note($instance, $url, $token) {
    // Endpoint de recherche
    $endpoint = '/api/notes/search-by-url';
    
    // Données pour la recherche
    $data = [
        'url' => $url
    ];
    
    // Effectuer la requête
    $result = misskey_api_request($instance, $endpoint, $data, $token);
    
    return $result;
}

/**
 * Ajoute une note aux favoris sur Misskey
 * 
 * @param string $instance Instance Misskey
 * @param string $note_id ID de la note à ajouter aux favoris
 * @param string $token Token d'accès
 * @return array Résultat de l'opération
 */
function add_to_favorites($instance, $note_id, $token) {
    global $config;
    
    // Endpoint pour ajouter aux favoris
    $endpoint = $config['misskey_api_endpoint'];
    
    // Données pour l'ajout aux favoris
    $data = [
        'noteId' => $note_id
    ];
    
    // Effectuer la requête
    $result = misskey_api_request($instance, $endpoint, $data, $token);
    
    return $result;
}

/**
 * Génère une URL d'autorisation OAuth pour Misskey
 * 
 * @param string $instance Instance Misskey
 * @param string $client_id ID de l'application
 * @return string URL d'autorisation
 */
function generate_oauth_url($instance, $client_id) {
    global $config;
    
    // Générer un état aléatoire pour la sécurité
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $state;
    $_SESSION['misskey_instance'] = $instance;
    
    // Construire l'URL de callback
    $callback_url = $config['app_url'] . '/callback.php';
    
    // Paramètres de la requête d'autorisation
    $params = [
        'client_id' => $client_id,
        'response_type' => 'code',
        'redirect_uri' => $callback_url,
        'scope' => 'write:favorites',
        'state' => $state
    ];
    
    // Construire l'URL d'autorisation
    $auth_url = "https://{$instance}/oauth/authorize?" . http_build_query($params);
    
    return $auth_url;
}