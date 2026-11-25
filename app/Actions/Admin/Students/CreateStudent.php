<?php

declare(strict_types=1);

namespace App\Actions\Admin\Students;

use App\Actions\Admin\Admissions\CreateStudentUser;
use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Students\LinkStudentEnrolments;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Creates a student account (or gives student access to an existing staff account with that email).
 */
final class CreateStudent
{
    public function __construct(
        private readonly CreateStudentUser $createStudentUser,
        private readonly AdminAudit $audit,
    ) {}

    public function existingStudent(string $email): ?User
    {
        return User::query()
            ->students()
            ->whereRaw('LOWER(email) = ?', [LinkStudentEnrolments::normalise($email)])
            ->first();
    }

    /**
     * @param  array{name: string, email: string, phone?: string|null}  $data
     */
    public function handle(User $actor, array $data): User
    {
        $phone = isset($data['phone']) && $data['phone'] !== '' ? $data['phone'] : null;
        $student = $this->createStudentUser->forEmail($data['email'], $data['name'], $phone);

        if ($student === null) {
            throw new ConflictHttpException('This email belongs to a deleted account.');
        }

        $this->audit->record(
            actor: $actor,
            action: 'student.created',
            target: $student,
            metadata: ['email' => $student->email],
            text: "Created student account for {$student->name}",
        );

        return $student;
    }
}
