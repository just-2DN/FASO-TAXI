<?php
// En-tête commun des pages du module Colis
// Variables à définir avant l'inclusion : $titre_page et $liens
require_once __DIR__ . '/security.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo colis_e($titre_page); ?> - FASO-TAXI</title>
    <link rel="stylesheet" href="../css/style.css">
</head>
<body>

<header class="entete">
    <h1><?php echo colis_e($titre_page); ?></h1>
    <nav class="menu">
        <?php foreach ($liens as $texte => $adresse) { ?>
            <?php if ($adresse === COLIS_PAGE_LOGOUT) { ?>
                <form method="post" action="<?php echo colis_e($adresse); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo colis_e(app_csrf_token()); ?>">
                    <button type="submit" class="bouton bouton-secondaire"><?php echo colis_e($texte); ?></button>
                </form>
            <?php } else { ?>
                <a href="<?php echo colis_e($adresse); ?>"><?php echo colis_e($texte); ?></a>
            <?php } ?>
        <?php } ?>
    </nav>
</header>

<main class="conteneur">
    <?php colis_afficher_message(); ?>
