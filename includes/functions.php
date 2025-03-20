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
 * Valide un jeton d'accès Misskey en effectuant une requête test
 * 
 * @param string $instance Instance Misskey
 * @param string $token Jeton d'accès à valider
 * @return array Résultat de la validation
 */
function validate_misskey_token($instance, $token) {
    // Test basique de connexion avec un simple ping
    $ping_result = misskey_api_request($instance, '/api/ping', [], $token);
    
    if (!$ping_result['success']) {
        return $ping_result;
    }
    
    // Test de récupération d'informations du compte actuel (permission la plus basique)
    $account_test = misskey_api_request($instance, '/api/i', [], $token);
    
    if (!$account_test['success']) {
        return [
            'success' => false,
            'message' => 'Le jeton est valide mais n\'a pas accès aux informations du compte. Assurez-vous d\'avoir accordé la permission "Afficher les informations du compte".',
            'data' => $account_test['data']
        ];
    }
    
    // Test de validation pour vérifier la permission d'ajouter aux favoris
    // On n'a pas besoin d'ajouter un favori réel, juste de vérifier si on peut voir les favoris
    $favorites_test = misskey_api_request($instance, '/api/i/favorites', ['limit' => 1], $token);
    
    if (!$favorites_test['success']) {
        return [
            'success' => false,
            'message' => 'Le jeton est valide mais n\'a pas accès aux favoris. Assurez-vous d\'avoir accordé les permissions "Afficher les favoris" et "Gérer les favoris".',
            'data' => $favorites_test['data']
        ];
    }
    
    // Tout est bon
    return [
        'success' => true,
        'message' => 'Jeton valide avec toutes les permissions nécessaires',
        'data' => [
            'account' => isset($account_test['data']['username']) ? $account_test['data']['username'] : 'Compte validé',
            'ping' => $ping_result['data']
        ]
    ];
}

/**
 * Recherche une note Mastodon sur le réseau fédéré de Misskey
 * Utilise l'endpoint ap/show qui s'est avéré le plus fiable avec différentes instances
 * 
 * @param string $instance Instance Misskey
 * @param string $url URL de la publication Mastodon
 * @param string $token Token d'accès
 * @return array Résultat de la recherche
 */
function search_federated_note($instance, $url, $token) {
    // Méthode principale: Utiliser ap/show qui fonctionne avec la plupart des instances
    $endpoint = '/api/ap/show';
    $data = [
        'uri' => $url
    ];
    
    // Effectuer la requête
    $result = misskey_api_request($instance, $endpoint, $data, $token);
    
    // Si la méthode principale a réussi, retourner le résultat
    if ($result['success'] && isset($result['data']) && !empty($result['data'])) {
        return $result;
    }
    
    // Méthode de secours 1: Essayer search-by-url (ancienne méthode)
    $fallback_result = misskey_api_request($instance, '/api/notes/search-by-url', ['url' => $url], $token);
    
    if ($fallback_result['success'] && isset($fallback_result['data']) && !empty($fallback_result['data'])) {
        return $fallback_result;
    }
    
    // Méthode de secours 2: Extraction et recherche par ID distant
    $urlParts = parse_url($url);
    $pathParts = isset($urlParts['path']) ? explode('/', trim($urlParts['path'], '/')) : [];
    
    if (count($pathParts) >= 4 && $pathParts[count($pathParts) - 2] === 'statuses') {
        $statusId = end($pathParts);
        $username = $pathParts[count($pathParts) - 3];
        $acctDomain = isset($urlParts['host']) ? $urlParts['host'] : '';
        
        if ($statusId && $username && $acctDomain) {
            $remoteId = "https://{$acctDomain}/users/{$username}/statuses/{$statusId}";
            
            $remote_result = misskey_api_request($instance, '/api/notes/show', ['uri' => $remoteId], $token);
            
            if ($remote_result['success'] && isset($remote_result['data']) && !empty($remote_result['data'])) {
                return $remote_result;
            }
        }
    }
    
    // Si aucune méthode n'a fonctionné, retourner le résultat de la méthode principale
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