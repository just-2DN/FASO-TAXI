<?php
declare(strict_types=1);

final class RegistrationValidationException extends InvalidArgumentException
{
    private array $errors;

    public function __construct(array $errors)
    {
        parent::__construct('Les données d’inscription sont invalides.');
        $this->errors = $errors;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}

final class AccountAlreadyExistsException extends RuntimeException
{
}

final class RegistrationService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function register(array $input): int
    {
        $errors = [];
        $nom = $this->requiredText($input['nom'] ?? null, 'nom', 100, $errors);
        $prenom = $this->requiredText($input['prenom'] ?? null, 'prenom', 100, $errors);
        $tel = $this->requiredText($input['tel'] ?? null, 'tel', 20, $errors);
        $email = $input['email'] ?? '';
        $password = $input['mot_de_passe'] ?? null;

        if ($tel !== '' && !preg_match('/^[0-9+ ]{8,20}$/D', $tel)) {
            $errors['tel'] = 'Le numéro de téléphone est invalide.';
        }
        if (
            !is_string($email)
            || ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 150))
        ) {
            $errors['email'] = 'L’adresse e-mail est invalide.';
        }
        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 4096) {
            $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        }
        if ($errors !== []) {
            throw new RegistrationValidationException($errors);
        }

        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO utilisateurs (nom, prenom, telephone, email, mot_de_passe, role) '
                . 'VALUES (:nom, :prenom, :telephone, :email, :password, :role)'
            );
            $statement->execute([
                'nom' => $nom,
                'prenom' => $prenom,
                'telephone' => $tel,
                'email' => $email === '' ? null : trim($email),
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'client',
            ]);
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw new AccountAlreadyExistsException(
                    'Ce numéro ou e-mail est déjà utilisé.',
                    0,
                    $exception
                );
            }
            throw $exception;
        }

        return (int) $this->pdo->lastInsertId();
    }

    private function requiredText($value, string $field, int $maxLength, array &$errors): string
    {
        if (!is_string($value)) {
            $errors[$field] = 'Ce champ est obligatoire.';
            return '';
        }

        $value = trim($value);
        if ($value === '' || mb_strlen($value, 'UTF-8') > $maxLength) {
            $errors[$field] = 'Ce champ est obligatoire et sa longueur maximale est dépassée.';
            return '';
        }

        return $value;
    }
}
