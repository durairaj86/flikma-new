<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Master\Department;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class UserController extends Controller
{
    public function fetchAllRows(Request $request)
    {

        $companyId = companyId();

        $statusCounts = [
            'user' => User::where('company_id', $companyId)->activeStatus()->count(),
            'employee' => User::where('company_id', $companyId)->where('role', 4)->count(),
            'terminated' => User::where('company_id', $companyId)->terminatedStatus()->count(),
            'allusers' => User::where('company_id', $companyId)->count(),
        ];

        $rows = User::with('department')
            ->select('id', 'name', 'email', 'phone', 'role', 'last_login', 'department_id', 'company_id', 'created_at')
            ->when($request->tab === 'user', function ($q) {
                $q->activeStatus();
            })
            ->when($request->tab === 'employee', function ($q) {
                $q->where('role', 4);
            })
            ->when($request->tab === 'terminated', function ($q) {
                $q->terminatedStatus();
            });

        return DataTables::eloquent($rows)
            ->addIndexColumn()
            ->setRowAttr([
                'data-id' => function ($model) {
                    return $model->id;
                    //return encryptId($model->id);
                },
                'class' => 'row-item',
            ])
            ->editColumn('role', function ($model) {
                return roleDisplay($model->role);
            })
            ->with(['statusCounts' => $statusCounts])
            ->editColumn('created_at', function ($model) {
                return Carbon::parse($model->created_at)->format('d-m-Y');
            })
            ->toJson();
    }

    /**
     * The Super User (role 1) is the person who registered the company: the company always has one, so in the employee module
     * they cannot be edited, terminated, reactivated or deleted, and nobody else can be given that role.
     */
    /**
     * User Rights: a user has their department's rights (rights_mode 'department') or rights of their own ('manual'). The manual
     * boxes start from the user's saved rights, or from their department's when none were saved yet.
     */
    public function rights($id)
    {
        $user = User::findOrFail($id);
        if ($this->protectedUser($user)) return $this->superUserRefused();
        // users also has a plain-text "department" column, which hides the relation: read the department itself
        $department = $user->department_id ? Department::find($user->department_id) : null;

        $departmentRights = rightsMatrix($user->department_id
            ? \App\Models\Master\DepartmentModulePermission::effectiveFor((int) $user->department_id)
            : collect());
        $own = \App\Models\Master\UserModulePermission::effectiveFor((int) $user->id);
        $rights = $own->isNotEmpty() ? rightsMatrix($own) : $departmentRights;

        // the department's ticks per box, shown (locked) while "Apply department rights" is chosen
        $departmentBoxes = array_map(fn ($r) => array_intersect_key($r, array_flip(['view', 'create', 'edit', 'delete', 'approve', 'confirm', 'own_only'])), $departmentRights);

        return view('modules.master.user.user-rights', compact('user', 'department', 'rights', 'departmentBoxes'));
    }

    public function saveRights(Request $request, $id)
    {
        $user = User::findOrFail($id);
        if ($this->protectedUser($user)) return $this->superUserRefused();
        $request->validate(['rights_mode' => ['required', Rule::in(['department', 'manual'])]]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $user) {
            $user->rights_mode = $request->input('rights_mode');
            $user->save();
            // department rights keep the user's own rows, so switching back to manual brings them back
            if ($user->rights_mode !== 'manual') return;

            $rights = (array) $request->input('rights', []);
            $offered = rightActions();
            foreach (appRights() as $module => $right) {
                if ($right['owner_only']) continue;   // the Super User's alone
                $values = [];
                foreach (['view', 'create', 'edit', 'delete', 'approve', 'confirm'] as $action) {
                    // an action the section does not have is saved off (the screen shows no box for it)
                    $values['can_' . $action] = in_array($action, $offered[$module], true) && !empty($rights[$module][$action]);
                }
                $values['own_only'] = ownOnlyOffered($module) && !empty($rights[$module]['own_only']) && !empty($rights[$module]['view']);
                \App\Models\Master\UserModulePermission::updateOrCreate(
                    ['user_id' => $user->id, 'module' => $module],
                    $values + ['company_id' => companyId()]
                );
            }
        });
        \App\Models\Master\UserModulePermission::forgetEffective();

        return response()->json([
            'status' => 'success',
            'message' => $user->rights_mode === 'manual' ? __('Manual rights saved for this user') : __('This user now has the rights of their department'),
            'module_id' => $user->id,
        ]);
    }

    private function protectedUser(?User $user): bool
    {
        return $user && isSuperUser($user);
    }

    private function superUserRefused(): \Illuminate\Http\JsonResponse
    {
        return response()->json(['status' => 'error', 'message' => __('The Super User cannot be edited, terminated or deleted here.')], 403);
    }

    public function modal(): \Illuminate\Contracts\View\Factory|\Illuminate\Contracts\View\View
    {
        $user = new User();
        $departments = Department::all()->pluck('name', 'id');
        return view('modules.master.user.user-form', compact('user', 'departments'));
    }

    public function edit($id)
    {
        $user = User::findOrFail($id);
        abort_if($this->protectedUser($user), 403, __('The Super User cannot be edited, terminated or deleted here.'));
        $departments = Department::all()->pluck('name', 'id');
        return view('modules.master.user.user-form', compact('user', 'departments'));
    }

    public function store(Request $request)
    {
        // Common validation rules
        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'required|min:10|max:15',
            'department' => 'nullable|int',

            'login_permission' => 'required',
            'password' => 'nullable|string|min:8|max:50',

            'role' => 'required|string|min:0',
            'status' => 'required|string|min:0',

            // employee / payroll profile
            'designation' => 'nullable|string|max:100',
            'gender' => 'nullable|integer|in:0,1,2',
            'joining_date' => 'nullable|date',
            'dob' => 'nullable|date',
            'terminated_at' => 'nullable|date',
            'device_user_id' => ['nullable', 'string', 'max:64', \Illuminate\Validation\Rule::unique('users', 'device_user_id')->where('company_id', companyId())->ignore($request->input('data-id'))],
        ];

        // Validate request
        $validated = $request->validate($rules);


        // The Super User role is the company owner's alone: it can't be given to anyone (the form does not offer it, this stops a posted value)
        if ((int) $request->input('role') === 1) {
            return response()->json(['status' => 'error', 'message' => __('The Super User role cannot be assigned.')], 422);
        }

        // Save customer
        if (isset($request['data-id']) and filled($request['data-id'])) {
            $user = User::findOrFail($request->input('data-id'));
            if ($this->protectedUser($user)) {
                return $this->superUserRefused();
            }
        } else {
            $user = new User();
            $user->company_id = companyId();
        }
        // Could this person sign in before this save? (A new person, or one whose login was off, has no password anyone knows.)
        $couldLogin = $user->exists && $user->login_permission === 'yes' && $user->login_enabled !== false;
        $wantsLogin = $request->input('login_permission') === 'yes';

        $user->name = $request->input('name');
        $user->email = $request->input('email');
        $user->phone = $request->input('phone');
        $user->department_id = $request->input('department');
        $user->login_permission = $request->input('login_permission');

        // Login switched on for someone who could not sign in before (a new employee, or login was off): a password is needed.
        // For someone who can already sign in, leaving it empty keeps their password; a password is only taken when login is on.
        $passwordChanged = false;
        if ($wantsLogin && $request->filled('password')) {
            $user->password = bcrypt($request->input('password'));
            $passwordChanged = $user->exists;
        } elseif ($wantsLogin && !$couldLogin) {
            return response()->json(['status' => 'error', 'message' => __('Enter a password for this employee, or turn Login Permission off.')], 422);
        } elseif (!$user->exists) {
            // No login: a random password nobody knows, so the account can never be used to sign in.
            $user->password = bcrypt(\Illuminate\Support\Str::random(40));
        }

        $user->status = $request->input('status');
        $user->role = $request->input('role');
        $user->address_1 = $request->input('address1');
        $user->address_2 = $request->input('address2');
        $user->state = $request->input('state');
        $user->city = $request->input('city');
        $user->postal_code = $request->input('postal_code');
        $user->country = $request->input('country');
        $user->alternate_email = $request->input('alt_email');
        $user->remark = $request->input('remark');

        // Everyone in this list is an employee. Shift, bank, GOSI ... are kept under Payroll > Employee Profiles.
        $user->is_employee = true;
        $user->department = $request->filled('department') ? \App\Models\Master\Department::find($request->input('department'))?->name : null;
        $user->login_enabled = $request->input('login_permission') === 'yes';
        foreach (['designation', 'gender', 'joining_date', 'dob', 'device_user_id'] as $f) {
            $user->{$f} = $request->filled($f) ? $request->input($f) : null;
        }
        // Last working day: the date given, else the one kept, else today (end of service is worked out to it).
        $user->terminated_at = $user->status === 'active' ? null : ($request->filled('terminated_at') ? $request->input('terminated_at') : ($user->terminated_at ?? today()));
        if ($passwordChanged && (int) Auth::id() !== (int) $user->id) {
            // the old password may be known to someone else: end every sign-in of this person (a new token no session holds, and a new remember-me token)
            $user->login_token = \Illuminate\Support\Str::random(40);
            $user->setRememberToken(\Illuminate\Support\Str::random(60));
        }
        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => __('Employee saved successfully'),
            'module_id' => $user->id,
        ]);
    }

    public function profile()
    {
        $user = Auth::user();
        return view('modules.settings.account', compact('user'));
    }

    public function profileUpdate(Request $request)
    {
        $user = auth()->user();

        $rules = [
            'full_name' => ['required', 'string', 'min:4', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'profile_photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif', 'max:2048'], // Max 2MB

            // Password fields are only required if the user attempts to change their password
            'current_password' => [
                'nullable',
                // Only validate current_password if a new password is provided
                Rule::requiredIf($request->filled('new_password')),
                'string',
            ],
            'new_password' => [
                'nullable',
                'string',
                'min:8',
                'confirmed', // Requires 'new_password_confirmation' field to match
            ],
            // 'new_password_confirmation' is automatically handled by the 'confirmed' rule on new_password
        ];

        $validatedData = $request->validate($rules);

        if ($request->filled('current_password')) {
            if (!Hash::check($request->current_password, $user->password)) {
                return back()->withErrors(['current_password' => 'The provided current password does not match our records.'])
                    ->withInput();
            }
        }

        $updateData = [
            'name' => $validatedData['full_name'],
            'phone' => $validatedData['phone'],
        ];

        // Handle password change if 'new_password' is provided and validation passed
        if ($request->filled('new_password')) {
            $updateData['password'] = Hash::make($validatedData['new_password']);
        }

        if ($request->hasFile('profile_photo')) {
            $file = $request->file('profile_photo');
            $fileName = time() . '_' . $file->getClientOriginalName();

            // Define the path relative to the disk root
            $relativeStoragePath = 'profile-photos/' . $user->company_id . '/' . $user->id;

            try {
                // Laravel's storeAs throws an exception on failure, so we rely on that.
                $path = $file->storeAs($relativeStoragePath, $fileName, 'public');

                // This block only runs if $path was successfully assigned (i.e., the file was saved)
                if ($path) {
                    // Delete the old photo only if the new one was successfully saved
                    if ($user->profile_photo_path) {
                        // If the path already has 'storage/' prefix, remove it for deletion
                        $oldPath = $user->profile_photo_path;
                        if (strpos($oldPath, 'storage/') === 0) {
                            $oldPath = substr($oldPath, 8); // Remove 'storage/' prefix
                        }
                        Storage::disk('public')->delete($oldPath);
                    }

                    // Store the path in a consistent format - without 'storage/' prefix
                    // The 'storage/' prefix should be added only when displaying the image in views
                    $updateData['profile_photo_path'] = $path;
                }

            } catch (\Exception $e) {
                // Log the actual exception message from the server/filesystem
                \Log::error("File upload failed for user ID {$user->id}: " . $e->getMessage());

                // Return a user-friendly error response
                return response()->json([
                    'status' => 'error',
                    'message' => __('File upload failed: ') . $e->getMessage(),
                ], 500);
            }
        }
// Continue with the rest of your update logic...
        $user->update($updateData);

        return response()->json([
            'status' => 'success',
            'message' => __('Profile updated successfully'),
            'module_id' => $user->id,
        ]);
    }

    public function actions($id)
    {
        $user = User::select('id', 'status', 'role')->findOrFail($id);
        $isActive = $user->hasActiveStatus();

        $contextMenu = collect([]);

        // The Super User can only be viewed here: no Edit, Terminate or Delete
        if ($this->protectedUser($user)) {
            $contextMenu->push([
                'label' => __('View'),
                'code' => '01CSVW',
                'id' => 'row_view',
                'class' => 'row_view',
                'data-id' => $user->id,
                'type' => 'item',
                'icon' => 'view'
            ]);

            return response()->json($contextMenu->values());
        }

        // Direct menu items
        $contextMenu->push([
            'label' => __('View'),
            'code' => '01CSVW',
            'id' => 'row_view',
            'class' => 'row_view',
            'data-id' => $user->id,
            'type' => 'item',
            'icon' => 'view'
        ], [
            'label' => __('Edit'),
            'code' => '01CSED',
            'id' => 'row_edit',
            'class' => 'row_edit',
            'data-id' => $user->id,
            'type' => 'item',
            'icon' => 'edit'
        ], [
            // the user's department rights, or rights of their own
            'label' => __('User Rights'),
            'code' => '01CSED',
            'id' => 'row_rights',
            'class' => 'row_rights',
            'data-id' => $user->id,
            'type' => 'item',
            'icon' => 'verified'
        ], [
            // A user that has any history can't be deleted — terminating (or re-activating) is the way to take them out of use.
            'label' => $isActive ? __('Terminate') : __('Reactivate'),
            'code' => '01CSTM',
            'id' => $isActive ? 'row_terminate' : 'row_reactivate',
            'class' => $isActive ? 'row_terminate' : 'row_reactivate',
            'data-id' => $user->id,
            'type' => 'item',
            'icon' => $isActive ? 'blocked' : 'confirmed'
        ], [
            'label' => __('Delete'),
            'code' => '01CSDL',
            'id' => 'row_delete',
            'class' => 'row_delete',
            'data-id' => $user->id,
            'type' => 'item',
            'icon' => 'delete'
        ]);

        return response()->json($contextMenu->values());
    }

    /** Terminate (take out of use, no login) or reactivate a user. */
    public function updateStatus($id, $status)
    {
        $user = User::findOrFail($id);
        if ($this->protectedUser($user)) {
            return $this->superUserRefused();
        }
        $active = $status === 'active';

        if (!$active && (int) Auth::id() === (int) $user->id) {
            return response()->json(['status' => 'error', 'message' => __('You cannot terminate your own account.')], 422);
        }

        $user->status = $active ? 'active' : 'terminated';
        $user->login_permission = $active ? 'yes' : 'no';
        $user->login_enabled = $active;
        $user->terminated_at = $active ? null : ($user->terminated_at ?? today());
        $user->save();

        return response()->json([
            'status' => 'success',
            'message' => $active ? __('Employee reactivated.') : __('Employee terminated.'),
        ]);
    }

    /** Delete a user — refused when payroll, created records or any other entries still point at them. */
    public function delete($id)
    {
        $user = User::findOrFail($id);
        if ($this->protectedUser($user)) {
            return $this->superUserRefused();
        }
        $guard = app(\App\Services\DeletionGuard::class);
        $why = $guard->blockers('user', (int) $id);
        if ($why) {
            return response()->json([
                'status' => 'error',
                'message' => __('This :what cannot be deleted: :why.', ['what' => __('user'), 'why' => implode('; ', $why)]),
                'reasons' => $why,
                'hint' => __('Clear these, or terminate the user instead.'),
            ], 422);
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $guard, $id) {
            $guard->clearUserPreferences((int) $id);
            $user->delete();
        });

        return response()->json(['status' => 'success', 'message' => __('User deleted successfully')]);
    }

    public function overview($id)
    {
        $user = User::with('department')->findOrFail($id);
        return view('modules.master.user.view-overview', compact('user'));
    }
}
