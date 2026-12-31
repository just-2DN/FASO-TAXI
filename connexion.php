<?php
declare(strict_types=1);

session_start();
require __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/security.php";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    app_verify_csrf();

    $identifiant = $_POST["identifiant"] ?? null;
    $motDePasse = $_POST["mot_de_passe"] ?? null;

    if (!is_string($identifiant) || !is_string($motDePasse)) {
        $message = "Identifiant ou mot de passe incorrect";
    } else {
        $identifiant = trim($identifiant);
        $request = $pdo->prepare(
            "SELECT id_utilisateur, telephone, email, mot_de_passe, role, statut "
            . "FROM utilisateurs WHERE telephone = :telephone OR email = :email LIMIT 1"
        );
        $request->execute([
            "telephone" => $identifiant,
            "email" => $identifiant,
        ]);
        $user = $request->fetch(PDO::FETCH_ASSOC);

        if (
            $user !== false
            && $user["statut"] === "actif"
            && password_verify($motDePasse, $user["mot_de_passe"])
        ) {
            session_regenerate_id(true);
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
            unset($_SESSION["admin_csrf"]);
            $_SESSION["id"] = (int) $user["id_utilisateur"];
            $_SESSION["role"] = $user["role"];

            $pages = [
                "client" => "client/reserver_taxi.php",
                "chauffeur" => "chauffeur/demandes.php",
                "livreur" => "livreur/demandes.php",
                "administrateur" => "admin/utilisateurs.php",
                "administrateur_secours" => "admin/utilisateurs.php",
            ];

            header("Location: " . ($pages[$user["role"]] ?? "profil.php"));
            exit;
        }

        $message = "Identifiant ou mot de passe incorrect";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <header class="entete">
        <h1>Connexion</h1>
        <nav class="menu"><a href="inscription.php">Créer un compte</a></nav>
    </header>
    <main class="conteneur">
        <?php if (!empty($message)): ?>
            <p class="message"><?= htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></p>
        <?php endif; ?>
        <form name="form_connexion" class="formulaire carte" method="post">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(app_csrf_token(), ENT_QUOTES, "UTF-8") ?>">
            <div class="champ">
                <label for="identifiant">Téléphone ou e-mail</label>
                <input type="text" id="identifiant" name="identifiant" autocomplete="username" required>
            </div>
            <div class="champ">
                <label for="mot_de_passe">Mot de passe</label>
                <input type="password" id="mot_de_passe" name="mot_de_passe" autocomplete="current-password" required>
            </div>
            <button type="submit" class="bouton bouton-principal">Se connecter</button>
        </form>
    </main>
</body>
</html>
