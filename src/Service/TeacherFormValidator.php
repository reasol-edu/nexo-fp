<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Validación de los formularios con los que Administración y la dirección de un centro crean y editan
 * docentes. Las contraseñas cumplen la misma política que las que elige cada docente ({@see PasswordPolicy}).
 */
final class TeacherFormValidator
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly PasswordPolicy $passwordPolicy,
    ) {}

    /**
     * @param array{first_name: string, last_name: string, username: string, email: string, password: string} $values
     *
     * @return array<string, string> mensajes de error por campo
     */
    public function validate(array $values, bool $passwordRequired): array
    {
        $errors = [];

        foreach (['first_name', 'last_name', 'username'] as $field) {
            if ($values[$field] === '') {
                $errors[$field] = $this->translator->trans('teacher.error.' . $field . '_required', [], 'admin');
            }
        }

        if ($values['email'] !== '' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = $this->translator->trans('teacher.error.email_invalid', [], 'admin');
        }

        if ($values['password'] === '') {
            if ($passwordRequired) {
                $errors['password'] = $this->translator->trans('teacher.error.password_required', [], 'admin');
            }
        } elseif (($violation = $this->passwordPolicy->firstViolationKey($values['password'], $values['username'])) !== null) {
            $errors['password'] = $this->translator->trans($violation, ['%min%' => PasswordPolicy::MIN_LENGTH], 'messages');
        }

        return $errors;
    }
}
