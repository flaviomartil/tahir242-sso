<?php

namespace App\Domain\Requests\Actions;

use App\Domain\Identity\Models\Department;
use App\Domain\Identity\Models\User;
use App\Domain\Requests\Enums\NewStaffStatus;
use App\Domain\Requests\Models\NewStaffRequest;
use App\Domain\Requests\Notifications\RequestNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Stores a new-staff account request (no sign-in needed) and asks the
 * department's head to confirm it. Without a HOD on record, super-admins
 * confirm instead.
 */
final class SubmitNewStaffRequest
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function handle(array $data, ?string $ip): NewStaffRequest
    {
        $department = Department::findOrFail($data['department_id']);
        $this->ensureNotADuplicate($data);

        $request = NewStaffRequest::create([
            'full_name' => trim($data['full_name']),
            'emp_id' => $data['emp_id'] ?: null,
            'email' => $data['email'] ?: null,
            'mobile' => $data['mobile'] ?: null,
            'department_id' => $department->getKey(),
            'designation' => $data['designation'] ?: null,
            'joining_date' => $data['joining_date'] ?: null,
            'application_ids' => array_values(array_map('intval', $data['application_ids'] ?? [])),
            'justification' => $data['justification'] ?: null,
            'requester_ip' => $ip,
            'status' => NewStaffStatus::Pending,
        ]);

        Notification::send(self::approvers($department), new RequestNotification(
            __('New staff account to confirm: :name', ['name' => $request->full_name]),
            __(':name (:designation) says they are joining :department. Please confirm.', [
                'name' => $request->full_name,
                'designation' => $request->designation ?: __('no designation given'),
                'department' => $department->name,
            ]),
            route('approvals.new-staff'),
        ));

        return $request;
    }

    /**
     * Refuses a request for someone who already has an account, or who
     * already has a request waiting to be confirmed or completed.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function ensureNotADuplicate(array $data): void
    {
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $empId = trim((string) ($data['emp_id'] ?? ''));

        if ($email !== '' && User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => __('An account with this email already exists. Ask the IT helpdesk if the person cannot sign in.')]);
        }

        $open = NewStaffRequest::query()->whereIn('status', [NewStaffStatus::Pending, NewStaffStatus::Approved]);

        if ($email !== '' && (clone $open)->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => __('A request for this person is already open. The helpdesk will create the account once it is confirmed.')]);
        }

        if ($empId !== '' && (clone $open)->where('emp_id', $empId)->exists()) {
            throw ValidationException::withMessages(['emp_id' => __('A request for this employee ID is already open.')]);
        }
    }

    /**
     * @return Collection<int, User>
     */
    public static function approvers(Department $department): Collection
    {
        if ($department->hod) {
            return collect([$department->hod]);
        }

        return Role::where('name', 'super-admin')->exists() ? User::role('super-admin')->get() : collect();
    }
}
