<?php

namespace App\Controllers;

use App\Models\UserModel;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Administrative user management controller (HU-04, HU-05, HU-36):
 * listing, searching, filtering, creation, edition, logical deactivation, full history, and reactivation of system users.
 */
class UserController extends BaseController
{
    public const USER_CREATED_MESSAGE                 = 'El usuario fue creado exitosamente.';
    public const USER_UPDATED_MESSAGE                 = 'Los datos del usuario fueron actualizados exitosamente.';
    public const USER_DEACTIVATED_MESSAGE             = 'El usuario fue dado de baja exitosamente.';
    public const USER_REACTIVATED_MESSAGE             = 'El usuario fue reactivado exitosamente.';
    public const USER_NOT_FOUND_MESSAGE               = 'El usuario solicitado no existe.';
    public const USER_ALREADY_DEACTIVATED_MESSAGE     = 'El usuario seleccionado ya se encuentra dado de baja.';
    public const USER_ALREADY_ACTIVE_MESSAGE          = 'El usuario seleccionado ya se encuentra activo.';
    public const SELF_DEACTIVATION_FORBIDDEN_MESSAGE  = 'No podés dar de baja tu propio usuario activo.';
    public const LAST_ADMIN_ROLE_CHANGE_MESSAGE       = 'No se puede quitar el rol de Administrador al único administrador activo del sistema.';
    public const DUPLICATE_EMAIL_MESSAGE              = 'Ya existe un usuario activo registrado con este correo electrónico.';
    public const DUPLICATE_DNI_MESSAGE                = 'Ya existe un usuario activo registrado con este DNI.';
    public const REACTIVATION_DUPLICATE_EMAIL_MESSAGE = 'No se puede reactivar el usuario porque ya existe un usuario activo con el mismo correo electrónico.';
    public const REACTIVATION_DUPLICATE_DNI_MESSAGE   = 'No se puede reactivar el usuario porque ya existe un usuario activo con el mismo DNI.';
    public const REACTIVATION_DUPLICATE_BOTH_MESSAGE  = 'No se puede reactivar el usuario porque ya existe un usuario activo con el mismo correo electrónico y el mismo DNI.';
    public const REACTIVATION_FAILED_MESSAGE          = 'No se pudo reactivar el usuario. Intentá nuevamente.';
    public const VALIDATION_ERROR_MESSAGE             = 'Revisá los campos marcados antes de guardar el usuario.';

    /**
     * Renders the paginated user directory with search, role filter, and soft-deleted toggle (HU-04 Scenarios 3 & 5).
     */
    public function index(): string
    {
        $userModel = model(UserModel::class);

        $searchQuery = trim((string) $this->request->getGet('q'));
        $roleFilter  = trim((string) $this->request->getGet('role'));

        if ($roleFilter === 'todos' || ! array_key_exists($roleFilter, UserModel::ROLE_LABELS)) {
            $roleFilter = '';
        }

        $includeDeleted = (string) $this->request->getGet('include_deleted') === '1';
        $page           = max(1, (int) $this->request->getGet('page'));
        $perPage        = (int) $this->request->getGet('per_page');
        $perPage        = $perPage > 0 ? min(50, $perPage) : 10;

        $filters = [
            'q'               => $searchQuery,
            'role'            => $roleFilter,
            'include_deleted' => $includeDeleted,
        ];

        $pagination = $userModel->searchAndPaginate($filters, $perPage, $page);
        $roleCounts = $userModel->getRoleCounts();

        return view('admin/users/index', array_merge($this->panelContext(
            pageTitle: 'Gestión de usuarios',
            breadcrumb: 'Usuarios',
            activeMenu: 'usuarios'
        ), [
            'users'          => $pagination['items'],
            'pagination'     => $pagination,
            'filters'        => $filters,
            'roleCounts'     => $roleCounts,
            'roleLabels'     => UserModel::ROLE_LABELS,
            'currentAdminId' => (int) session()->get('user_id', 0),
        ]));
    }

    /**
     * Renders the new user registration form for administrators (HU-04 Scenario 1).
     */
    public function create(): string
    {
        return view('admin/users/form', array_merge($this->panelContext(
            pageTitle: 'Nuevo usuario',
            breadcrumb: 'Usuarios / Nuevo usuario',
            activeMenu: 'usuarios'
        ), [
            'mode'             => 'create',
            'user'             => null,
            'operationalStats' => null,
            'roleLabels'       => UserModel::ROLE_LABELS,
            'roleDescriptions' => UserModel::ROLE_DESCRIPTIONS,
        ]));
    }

    /**
     * Validates and stores a new user with any of the four system roles (HU-04 Scenarios 1 & 2).
     */
    public function store(): RedirectResponse
    {
        $input    = $this->collectFormInput();
        $password = (string) $this->request->getPost('password');

        // Never persist plaintext passwords in session old-input flashdata.
        service('superglobals')->unsetPost('password');

        $validationData  = array_merge($input, ['password' => $password]);
        $validationRules = $this->buildValidationRules(isUpdate: false);

        $fieldErrors = [];
        if (! $this->validateData($validationData, $validationRules)) {
            $fieldErrors = $this->validator->getErrors();
        }

        $userModel       = model(UserModel::class);
        $duplicateErrors = $this->checkActiveUniqueness($userModel, $input['email'], $input['document_number'], null);
        $allErrors       = array_merge($fieldErrors, $duplicateErrors);

        if ($allErrors !== []) {
            $flashError = $duplicateErrors !== []
                ? implode(' ', array_values($duplicateErrors))
                : self::VALIDATION_ERROR_MESSAGE;

            return redirect()->to('/admin/usuarios/nuevo')
                ->withInput()
                ->with('errors', $allErrors)
                ->with('error', $flashError);
        }

        $roleId = $userModel->findRoleIdByName($input['role']);
        if ($roleId === null) {
            return redirect()->to('/admin/usuarios/nuevo')
                ->withInput()
                ->with('errors', ['role' => 'Seleccioná un rol válido.'])
                ->with('error', self::VALIDATION_ERROR_MESSAGE);
        }

        $userModel->insert([
            'role_id'         => $roleId,
            'first_name'      => $input['first_name'],
            'last_name'       => $input['last_name'],
            'document_number' => $input['document_number'],
            'email'           => $input['email'],
            'phone'           => $input['phone'],
            'address'         => $input['address'] !== '' ? $input['address'] : null,
            'password_hash'   => password_hash($password, PASSWORD_BCRYPT),
        ]);

        return redirect()->to('/admin/usuarios')
            ->with('success', self::USER_CREATED_MESSAGE);
    }

    /**
     * Renders the user edition form, including audit metadata and operational context (HU-04 Scenarios 4 & 5).
     */
    public function edit(int $id): RedirectResponse|string
    {
        $userModel = model(UserModel::class);
        $user      = $userModel->findByIdWithRole($id, true);

        if ($user === null) {
            return redirect()->to('/admin/usuarios')
                ->with('error', self::USER_NOT_FOUND_MESSAGE);
        }

        $operationalStats = $userModel->getUserOperationalSummary($id);

        return view('admin/users/form', array_merge($this->panelContext(
            pageTitle: 'Editar usuario',
            breadcrumb: 'Usuarios / Editar usuario',
            activeMenu: 'usuarios'
        ), [
            'mode'             => 'edit',
            'user'             => $user,
            'operationalStats' => $operationalStats,
            'roleLabels'       => UserModel::ROLE_LABELS,
            'roleDescriptions' => UserModel::ROLE_DESCRIPTIONS,
        ]));
    }

    /**
     * Validates and updates an existing user, keeping the current password hash when password is left blank (HU-04 Scenario 4).
     */
    public function update(int $id): RedirectResponse
    {
        $userModel = model(UserModel::class);
        $existing  = $userModel->findByIdWithRole($id, true);

        if ($existing === null) {
            return redirect()->to('/admin/usuarios')
                ->with('error', self::USER_NOT_FOUND_MESSAGE);
        }

        $input    = $this->collectFormInput();
        $password = (string) $this->request->getPost('password');

        // Never persist plaintext passwords in session old-input flashdata.
        service('superglobals')->unsetPost('password');

        $validationData  = array_merge($input, ['password' => $password]);
        $validationRules = $this->buildValidationRules(isUpdate: true);

        $fieldErrors = [];
        if (! $this->validateData($validationData, $validationRules)) {
            $fieldErrors = $this->validator->getErrors();
        }

        $duplicateErrors = [];
        // Uniqueness applies among active users (HU-04 business rule).
        if ($existing['deleted_at'] === null) {
            $duplicateErrors = $this->checkActiveUniqueness($userModel, $input['email'], $input['document_number'], $id);
        }

        // The platform must never be left without an active administrator (enforced on the server,
        // the client-side self-role confirmation modal is only a usability aid).
        $roleGuardErrors = $this->checkLastAdministratorRoleRetention($userModel, $existing, $input['role']);

        $businessErrors = array_merge($duplicateErrors, $roleGuardErrors);
        $allErrors      = array_merge($fieldErrors, $businessErrors);

        if ($allErrors !== []) {
            $flashError = $businessErrors !== []
                ? implode(' ', array_values($businessErrors))
                : self::VALIDATION_ERROR_MESSAGE;

            return redirect()->to('/admin/usuarios/editar/' . $id)
                ->withInput()
                ->with('errors', $allErrors)
                ->with('error', $flashError);
        }

        $roleId = $userModel->findRoleIdByName($input['role']);
        if ($roleId === null) {
            return redirect()->to('/admin/usuarios/editar/' . $id)
                ->withInput()
                ->with('errors', ['role' => 'Seleccioná un rol válido.'])
                ->with('error', self::VALIDATION_ERROR_MESSAGE);
        }

        $updatePayload = [
            'role_id'         => $roleId,
            'first_name'      => $input['first_name'],
            'last_name'       => $input['last_name'],
            'document_number' => $input['document_number'],
            'email'           => $input['email'],
            'phone'           => $input['phone'],
            'address'         => $input['address'] !== '' ? $input['address'] : null,
        ];

        // Only replace password_hash when a non-empty password was explicitly provided (HU-04 Scenario 4).
        if ($password !== '') {
            $updatePayload['password_hash'] = password_hash($password, PASSWORD_BCRYPT);
        }

        $userModel->update($id, $updatePayload);

        // If the administrator edited their own active account, keep session attributes synchronized.
        $session = session();
        if ((int) $session->get('user_id', 0) === $id) {
            $session->set([
                'user_email' => $input['email'],
                'user_name'  => trim($input['first_name'] . ' ' . $input['last_name']),
                'user_role'  => $input['role'],
            ]);
        }

        return redirect()->to('/admin/usuarios')
            ->with('success', self::USER_UPDATED_MESSAGE);
    }

    /**
     * Logically deactivates an active user while preserving their record and historical references (HU-05).
     *
     * The deactivation only happens when the request carries `confirmed=1`. Without it (for example when
     * JavaScript is disabled and the in-page confirmation modal never runs) a server-rendered confirmation
     * page is returned, so the "confirm the operation" step of Scenario 1 never depends on the client.
     */
    public function deactivate(int $id): RedirectResponse|string
    {
        $userModel = model(UserModel::class);
        $existing  = $userModel->findByIdWithRole($id, true);

        if ($existing === null) {
            return redirect()->to('/admin/usuarios')
                ->with('error', self::USER_NOT_FOUND_MESSAGE);
        }

        if ((int) session()->get('user_id', 0) === $id) {
            return redirect()->to('/admin/usuarios')
                ->with('error', self::SELF_DEACTIVATION_FORBIDDEN_MESSAGE);
        }

        if ($existing['deleted_at'] !== null) {
            return redirect()->to('/admin/usuarios')
                ->with('error', self::USER_ALREADY_DEACTIVATED_MESSAGE);
        }

        // No "last administrator" check is needed here: the caller is an active administrator
        // (AuthFilter + RoleFilter) and, thanks to the self-deactivation check above, never the target,
        // so at least one active administrator always remains.

        if ((string) $this->request->getPost('confirmed') !== '1') {
            return view('admin/users/deactivate_confirm', array_merge($this->panelContext(
                pageTitle: 'Confirmar baja de usuario',
                breadcrumb: 'Usuarios / Baja',
                activeMenu: 'usuarios'
            ), [
                'user'            => $existing,
                'targetRoleLabel' => UserModel::labelForRole((string) ($existing['role_name'] ?? '')),
            ]));
        }

        $userModel->delete($id);

        return redirect()->to('/admin/usuarios')
            ->with('success', self::USER_DEACTIVATED_MESSAGE);
    }

    /**
     * Renders the read-only full operational history of an active or deactivated user (HU-36 Scenarios 1 & 2).
     */
    public function history(int $id): RedirectResponse|string
    {
        $userModel = model(UserModel::class);
        $user      = $userModel->findByIdWithRole($id, true);

        if ($user === null) {
            return redirect()->to('/admin/usuarios')
                ->with('error', self::USER_NOT_FOUND_MESSAGE);
        }

        $pages = [
            'contracts_page'           => max(1, (int) $this->request->getGet('contracts_page')),
            'installments_page'        => max(1, (int) $this->request->getGet('installments_page')),
            'payments_page'            => max(1, (int) $this->request->getGet('payments_page')),
            'properties_page'          => max(1, (int) $this->request->getGet('properties_page')),
            'requests_page'            => max(1, (int) $this->request->getGet('requests_page')),
            'resolved_payments_page'   => max(1, (int) $this->request->getGet('resolved_payments_page')),
            'resolved_requests_page'   => max(1, (int) $this->request->getGet('resolved_requests_page')),
            'reviewed_properties_page' => max(1, (int) $this->request->getGet('reviewed_properties_page')),
        ];

        $roleName   = (string) ($user['role_name'] ?? '');
        $isOperator = in_array($roleName, [UserModel::ROLE_ADMIN, UserModel::ROLE_EMPLOYEE], true);

        $contracts      = $userModel->getUserContractsHistory($id, $pages['contracts_page']);
        $installments   = $userModel->getUserInstallmentsHistory($id, $pages['installments_page']);
        $payments       = $userModel->getUserPaymentsHistory($id, $pages['payments_page']);
        $properties     = $userModel->getUserPropertiesHistory($id, $pages['properties_page']);
        $rentalRequests = $userModel->getUserRentalRequestsHistory($id, $pages['requests_page']);

        $emptyPage = [
            'items'       => [],
            'total'       => 0,
            'perPage'     => UserModel::HISTORY_PER_PAGE,
            'currentPage' => 1,
            'totalPages'  => 1,
            'from'        => 0,
            'to'          => 0,
        ];

        $resolvedPayments   = $isOperator ? $userModel->getOperatorResolvedPaymentsHistory($id, $pages['resolved_payments_page']) : $emptyPage;
        $resolvedRequests   = $isOperator ? $userModel->getOperatorResolvedRequestsHistory($id, $pages['resolved_requests_page']) : $emptyPage;
        $reviewedProperties = $isOperator ? $userModel->getOperatorReviewedPropertiesHistory($id, $pages['reviewed_properties_page']) : $emptyPage;

        $fullName = trim(((string) ($user['first_name'] ?? '')) . ' ' . ((string) ($user['last_name'] ?? '')));

        return view('admin/users/history', array_merge($this->panelContext(
            pageTitle: 'Historial de usuario',
            breadcrumb: 'Usuarios / Historial',
            activeMenu: 'usuarios'
        ), [
            'user'               => $user,
            'targetFullName'     => $fullName,
            'targetRoleLabel'    => UserModel::labelForRole($roleName),
            'isOperator'         => $isOperator,
            'showProperties'     => $roleName === UserModel::ROLE_OWNER || $properties['total'] > 0,
            'showRentalRequests' => $roleName === UserModel::ROLE_TENANT || $rentalRequests['total'] > 0,
            'showContracts'      => ! $isOperator || $contracts['total'] > 0,
            'showInstallments'   => ! $isOperator || $installments['total'] > 0,
            'showPayments'       => ! $isOperator || $payments['total'] > 0,
            'showOperatorBlocks' => $isOperator,
            'contracts'          => $contracts,
            'installments'       => $installments,
            'payments'           => $payments,
            'properties'         => $properties,
            'rentalRequests'     => $rentalRequests,
            'resolvedPayments'   => $resolvedPayments,
            'resolvedRequests'   => $resolvedRequests,
            'reviewedProperties' => $reviewedProperties,
            'currentPages'       => [
                'contracts_page'           => $contracts['currentPage'],
                'installments_page'        => $installments['currentPage'],
                'payments_page'            => $payments['currentPage'],
                'properties_page'          => $properties['currentPage'],
                'requests_page'            => $rentalRequests['currentPage'],
                'resolved_payments_page'   => $resolvedPayments['currentPage'],
                'resolved_requests_page'   => $resolvedRequests['currentPage'],
                'reviewed_properties_page' => $reviewedProperties['currentPage'],
            ],
        ]));
    }

    /**
     * Reactivates a soft-deleted user by clearing `deleted_at`, keeping their existing record and password (HU-36 Scenarios 3 & 4).
     *
     * Like {@see deactivate()}, requires `confirmed=1` to perform the write; without it (e.g. JavaScript disabled),
     * renders a server-side confirmation screen (`reactivate_confirm.php`).
     */
    public function reactivate(int $id): RedirectResponse|string
    {
        $userModel = model(UserModel::class);
        $existing  = $userModel->findByIdWithRole($id, true);

        if ($existing === null) {
            return redirect()->to('/admin/usuarios')
                ->with('error', self::USER_NOT_FOUND_MESSAGE);
        }

        $returnTo = $this->normalizeReturnTarget((string) $this->request->getPost('return_to'));

        if ($existing['deleted_at'] === null) {
            return redirect()->to($this->resolveReactivationRedirect($id, $returnTo, isError: true))
                ->with('error', self::USER_ALREADY_ACTIVE_MESSAGE);
        }

        if ((string) $this->request->getPost('confirmed') !== '1') {
            return view('admin/users/reactivate_confirm', array_merge($this->panelContext(
                pageTitle: 'Confirmar reactivación de usuario',
                breadcrumb: 'Usuarios / Reactivar',
                activeMenu: 'usuarios'
            ), [
                'user'            => $existing,
                'targetRoleLabel' => UserModel::labelForRole((string) ($existing['role_name'] ?? '')),
                'returnTo'        => $returnTo,
                'cancelUrl'       => $this->resolveReactivationRedirect($id, $returnTo, isError: true),
            ]));
        }

        $result = $userModel->reactivateUser($id);

        if (! $result['ok']) {
            $message = match ($result['error']) {
                UserModel::ERROR_CONFLICT       => $this->buildReactivationConflictMessage($result['conflicts']),
                UserModel::ERROR_ALREADY_ACTIVE => self::USER_ALREADY_ACTIVE_MESSAGE,
                UserModel::ERROR_NOT_FOUND      => self::USER_NOT_FOUND_MESSAGE,
                default                         => self::REACTIVATION_FAILED_MESSAGE,
            };

            return redirect()->to($this->resolveReactivationRedirect($id, $returnTo, isError: true))
                ->with('error', $message);
        }

        return redirect()->to($this->resolveReactivationRedirect($id, $returnTo, isError: false))
            ->with('success', self::USER_REACTIVATED_MESSAGE);
    }

    /**
     * Collects and normalizes user form fields from the POST request.
     *
     * @return array{
     *     first_name: string,
     *     last_name: string,
     *     document_number: string,
     *     email: string,
     *     phone: string,
     *     address: string,
     *     role: string
     * }
     */
    private function collectFormInput(): array
    {
        $rawDni        = trim((string) $this->request->getPost('document_number'));
        $normalizedDni = preg_replace('/[\.\s-]+/', '', $rawDni) ?? $rawDni;

        return [
            'first_name'      => self::collapseSpaces((string) $this->request->getPost('first_name')),
            'last_name'       => self::collapseSpaces((string) $this->request->getPost('last_name')),
            'document_number' => $normalizedDni,
            'email'           => strtolower(trim((string) $this->request->getPost('email'))),
            'phone'           => trim((string) $this->request->getPost('phone')),
            'address'         => trim((string) $this->request->getPost('address')),
            'role'            => trim((string) $this->request->getPost('role')),
        ];
    }

    /**
     * Builds server-side validation rules for creating or updating a user.
     *
     * @return array<string, array<string, mixed>>
     */
    private function buildValidationRules(bool $isUpdate): array
    {
        $allowedRoles = implode(',', array_keys(UserModel::ROLE_LABELS));

        $rules = [
            'first_name' => [
                'label'  => 'Nombre',
                'rules'  => 'required|min_length[2]|max_length[100]|valid_person_name',
                'errors' => [
                    'required'   => 'Ingresá el nombre del usuario.',
                    'min_length' => 'El nombre debe tener al menos 2 caracteres.',
                    'max_length' => 'El nombre no puede superar los 100 caracteres.',
                    'valid_person_name' => self::NAME_FORMAT_MESSAGE_FIRST,
                ],
            ],
            'last_name' => [
                'label'  => 'Apellido',
                'rules'  => 'required|min_length[2]|max_length[100]|valid_person_name',
                'errors' => [
                    'required'   => 'Ingresá el apellido del usuario.',
                    'min_length' => 'El apellido debe tener al menos 2 caracteres.',
                    'max_length' => 'El apellido no puede superar los 100 caracteres.',
                    'valid_person_name' => self::NAME_FORMAT_MESSAGE_LAST,
                ],
            ],
            'document_number' => [
                'label'  => 'DNI',
                'rules'  => 'required|is_natural|min_length[6]|max_length[20]',
                'errors' => [
                    'required'      => 'Ingresá el DNI del usuario.',
                    'is_natural'    => self::DNI_FORMAT_MESSAGE,
                    'min_length'    => 'El DNI debe tener al menos 6 caracteres.',
                    'max_length'    => 'El DNI no puede superar los 20 caracteres.',
                ],
            ],
            'email' => [
                'label'  => 'Correo electrónico',
                'rules'  => 'required|valid_email|max_length[255]',
                'errors' => [
                    'required'    => 'Ingresá el correo electrónico.',
                    'valid_email' => 'Ingresá un correo electrónico con formato válido.',
                    'max_length'  => 'El correo electrónico no puede superar los 255 caracteres.',
                ],
            ],
            'phone' => [
                'label'  => 'Teléfono',
                'rules'  => 'required|max_length[30]|valid_phone',
                'errors' => [
                    'required'   => 'Ingresá el teléfono de contacto.',
                    'max_length' => 'El teléfono no puede superar los 30 caracteres.',
                    'valid_phone' => 'Ingresá un teléfono válido con entre 6 y 15 dígitos. Podés usar +, espacios, paréntesis, puntos y guiones.',
                ],
            ],
            'address' => [
                'label'  => 'Dirección',
                'rules'  => 'permit_empty|max_length[255]',
                'errors' => [
                    'max_length' => 'La dirección no puede superar los 255 caracteres.',
                ],
            ],
            'role' => [
                'label'  => 'Rol',
                'rules'  => "required|in_list[{$allowedRoles}]",
                'errors' => [
                    'required' => 'Seleccioná un rol para el usuario.',
                    'in_list'  => 'El rol seleccionado no es válido.',
                ],
            ],
        ];

        if ($isUpdate) {
            $rules['password'] = [
                'label'  => 'Contraseña',
                'rules'  => 'permit_empty|min_length[8]|max_length[255]|strong_password',
                'errors' => [
                    'min_length' => 'La nueva contraseña debe tener al menos 8 caracteres.',
                    'max_length' => 'La contraseña supera la longitud permitida.',
                    'strong_password' => 'La contraseña debe tener al menos 8 caracteres, una mayúscula, un número y un símbolo.',
                ],
            ];
        } else {
            $rules['password'] = [
                'label'  => 'Contraseña',
                'rules'  => 'required|min_length[8]|max_length[255]|strong_password',
                'errors' => [
                    'required'   => 'Ingresá una contraseña inicial.',
                    'min_length' => 'La contraseña debe tener al menos 8 caracteres.',
                    'max_length' => 'La contraseña supera la longitud permitida.',
                    'strong_password' => 'La contraseña debe tener al menos 8 caracteres, una mayúscula, un número y un símbolo.',
                ],
            ];
        }

        return $rules;
    }

    /**
     * Checks email and document_number uniqueness across active users (HU-04 Scenario 2).
     *
     * @return array<string, string>
     */
    private function checkActiveUniqueness(
        UserModel $userModel,
        string $email,
        string $documentNumber,
        ?int $excludeUserId
    ): array {
        $errors = [];

        if ($email !== '' && $userModel->existsActiveEmail($email, $excludeUserId)) {
            $errors['email'] = self::DUPLICATE_EMAIL_MESSAGE;
        }

        if ($documentNumber !== '' && $userModel->existsActiveDocumentNumber($documentNumber, $excludeUserId)) {
            $errors['document_number'] = self::DUPLICATE_DNI_MESSAGE;
        }

        return $errors;
    }

    /**
     * Rejects removing the administrator role from the only active administrator (HU-04 role edition).
     *
     * @param array<string, mixed> $existing User row as returned by UserModel::findByIdWithRole()
     *
     * @return array<string, string>
     */
    private function checkLastAdministratorRoleRetention(UserModel $userModel, array $existing, string $newRole): array
    {
        $isActiveAdmin = $existing['deleted_at'] === null
            && (string) ($existing['role_name'] ?? '') === UserModel::ROLE_ADMIN;

        if (
            $isActiveAdmin
            && $newRole !== UserModel::ROLE_ADMIN
            && $userModel->countActiveByRole(UserModel::ROLE_ADMIN) <= 1
        ) {
            return ['role' => self::LAST_ADMIN_ROLE_CHANGE_MESSAGE];
        }

        return [];
    }

    /**
     * Restricts post-reactivation redirect tokens to a fixed allowlist so open redirects are impossible.
     */
    private function normalizeReturnTarget(string $rawTarget): string
    {
        return match (trim($rawTarget)) {
            'index', 'edit', 'history' => trim($rawTarget),
            default                    => 'history',
        };
    }

    private function resolveReactivationRedirect(int $userId, string $returnTo, bool $isError): string
    {
        return match ($returnTo) {
            'index' => $isError ? '/admin/usuarios?include_deleted=1' : '/admin/usuarios',
            'edit'  => '/admin/usuarios/editar/' . $userId,
            default => '/admin/usuarios/historial/' . $userId,
        };
    }

    /**
     * Builds the user-facing conflict message indicating which unique field(s) are already in use by an active user.
     *
     * @param list<string> $conflicts
     */
    private function buildReactivationConflictMessage(array $conflicts): string
    {
        $hasEmail = in_array('email', $conflicts, true);
        $hasDni   = in_array('document_number', $conflicts, true);

        if ($hasEmail && $hasDni) {
            return self::REACTIVATION_DUPLICATE_BOTH_MESSAGE;
        }

        if ($hasEmail) {
            return self::REACTIVATION_DUPLICATE_EMAIL_MESSAGE;
        }

        if ($hasDni) {
            return self::REACTIVATION_DUPLICATE_DNI_MESSAGE;
        }

        return self::REACTIVATION_DUPLICATE_BOTH_MESSAGE;
    }
}
