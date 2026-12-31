<?php
define('COLIS_PAGE_LOGIN', '../connexion.php');
define('COLIS_PAGE_LOGOUT', '../deconnexion.php');

if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

function colis_e($texte) {
    return htmlspecialchars((string)$texte, ENT_QUOTES, 'UTF-8');
}

function colis_post($nom) {
    if (isset($_POST[$nom]) && is_string($_POST[$nom])) {
        return trim($_POST[$nom]);
    }
    return '';
}

function colis_verifier_role($role) {
    if (!isset($_SESSION['id']) || !isset($_SESSION['role']) || $_SESSION['role'] != $role) {
        header('Location: ' . COLIS_PAGE_LOGIN);
        exit();
    }
    return (int)$_SESSION['id'];
}

function colis_message($texte, $type = 'succes') {
    $_SESSION['message_colis'] = array('texte' => $texte, 'type' => $type);
}
function colis_afficher_message() {
    if (isset($_SESSION['message_colis'])) {
        $m = $_SESSION['message_colis'];
        unset($_SESSION['message_colis']);
        echo '<div class="alerte alerte-' . colis_e($m['type']) . '">' . colis_e($m['texte']) . '</div>';
    }
}
function colis_statut_texte($statut) {
    if ($statut == 'en_attente_paiement') {
        return 'En attente de paiement';
    } elseif ($statut == 'en_attente_validation') {
        return 'En attente de validation';
    } elseif ($statut == 'acceptee') {
        return 'Acceptée';
    } elseif ($statut == 'refusee') {
        return 'Refusée';
    } elseif ($statut == 'en_cours') {
        return 'Récupéré - en cours de livraison';
    } elseif ($statut == 'terminee') {
        return 'Livré';
    } elseif ($statut == 'annulee') {
        return 'Annulée';
    }
    return $statut;
}

function colis_badge($statut) {
    return '<span class="badge badge-' . colis_e($statut) . '">' . colis_e(colis_statut_texte($statut)) . '</span>';
}
function colis_date($date) {
    if ($date == null || $date == '') {
        return '-';
    }
    return date('d/m/Y H:i', strtotime($date));
}
?>
