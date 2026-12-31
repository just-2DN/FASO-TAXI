<?php
require "config/database.php";
require_once "includes/security.php";
require_once "includes/registration_service.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  app_verify_csrf();
  try {
    (new RegistrationService($pdo))->register($_POST);
    header("Location: connexion.php");
    exit;
  } catch (RegistrationValidationException $exception) {
    $message = implode(' ', $exception->getErrors());
  } catch (AccountAlreadyExistsException $exception) {
    $message = $exception->getMessage();
  }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <header class="entete">
        <h1>Inscription</h1>
        <nav class="menu"><a href="connexion.php">Se connecter</a></nav>
    </header>
    <main class="conteneur">
        <?php if (!empty($message)): ?>
            <p class="message"><?= htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
        <?php endif; ?>
        <form name="form_inscription" class="formulaire carte" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
            <div class="champ">
                <label for="nom">Nom</label>
                <input type="text" id="nom" name="nom" required>
            </div>
            <div class="champ">
                <label for="prenom">Prénom</label>
                <input type="text" id="prenom" name="prenom" required>
            </div>
            <div class="champ">
                <label for="tel">Téléphone</label>
                <input type="tel" id="tel" name="tel" required>
            </div>
            <div class="champ">
                <label for="email">E-mail (facultatif)</label>
                <input type="email" id="email" name="email">
            </div>
            <div class="champ">
                <label for="mot_de_passe">Mot de passe</label>
                <input type="password" id="mot_de_passe" name="mot_de_passe" minlength="8" required>
            </div>
            <button type="submit" class="bouton bouton-principal">S'inscrire</button>
        </form>
    </main>
</body>
</html>
