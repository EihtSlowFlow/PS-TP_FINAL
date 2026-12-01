<?php

namespace App\Models;

use CodeIgniter\Model;
use Throwable;

/**
 * Bank account where an owner receives their settlements (HU-35): bank, holder, CBU and an optional alias.
 *
 * An owner has at most one account (UNIQUE on `user_id`); saving it again replaces the data. Only the owner and the
 * administrator see it, never the tenants nor the public pages, and it is never written to the logs.
 */
class OwnerPayoutAccountModel extends Model
{
    public const BANK_NAME_MAX_LENGTH = 100;
    public const HOLDER_MAX_LENGTH    = 150;
    public const CBU_LENGTH           = 22;
    public const ALIAS_MIN_LENGTH     = 6;
    public const ALIAS_MAX_LENGTH     = 20;

    protected $table            = 'owner_payout_accounts';
    protected $primaryKey       = 'id';
    protected $useAutoIncrement = true;
    protected $returnType       = 'array';
    protected $useSoftDeletes   = false;
    protected $protectFields    = true;
    protected $allowedFields    = ['user_id', 'bank_name', 'account_holder', 'cbu', 'alias'];

    protected $useTimestamps = true;
    protected $dateFormat    = 'datetime';
    protected $createdField  = 'created_at';
    protected $updatedField  = 'updated_at';

    /**
     * The account of an owner, or null when they have not loaded it.
     *
     * @return array<string, mixed>|null
     */
    public function findForOwner(int $ownerId): ?array
    {
        if ($ownerId <= 0) {
            return null;
        }

        $row = $this->where('user_id', $ownerId)->first();

        return is_array($row) ? $row : null;
    }

    /**
     * Normalizes what the owner typed: trims every field, collapses the spaces of the bank and the holder, removes the
     * spaces, dots and dashes people type inside a CBU, and upper-cases the alias (banks treat it case-insensitively).
     *
     * @param array<string, mixed> $input
     *
     * @return array{bank_name: string, account_holder: string, cbu: string, alias: string}
     */
    public static function normalize(array $input): array
    {
        $text = static function (mixed $value): string {
            if (! is_string($value)) {
                return '';
            }

            return preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        };

        $cbu   = is_string($input['cbu'] ?? null) ? preg_replace('/[\s.\-]/u', '', $input['cbu']) : '';
        $alias = is_string($input['alias'] ?? null) ? trim($input['alias']) : '';

        return [
            'bank_name'      => $text($input['bank_name'] ?? null),
            'account_holder' => $text($input['account_holder'] ?? null),
            'cbu'            => (string) $cbu,
            'alias'          => mb_strtoupper($alias),
        ];
    }

    /**
     * Checks the account data (HU-35 Scenario 2 and business rules): bank and holder are mandatory, without control
     * characters and within the column sizes; the CBU is exactly 22 digits; the alias is optional and, when present,
     * 6 to 20 letters, digits, dots or dashes.
     *
     * @param array{bank_name: string, account_holder: string, cbu: string, alias: string} $data Already normalized
     *
     * @return array<string, string> Error message per field; empty when the data is valid
     */
    public static function validateAccount(array $data): array
    {
        $errors = [];

        $checkText = static function (string $value, string $field, string $label, int $max) use (&$errors): void {
            if ($value === '') {
                $errors[$field] = sprintf('Ingresá %s.', $label);
            } elseif (preg_match('//u', $value) !== 1 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                $errors[$field] = 'El campo tiene caracteres no válidos.';
            } elseif (mb_strlen($value) > $max) {
                $errors[$field] = sprintf('No puede superar los %d caracteres.', $max);
            }
        };

        $checkText($data['bank_name'], 'bank_name', 'el banco', self::BANK_NAME_MAX_LENGTH);
        $checkText($data['account_holder'], 'account_holder', 'el titular de la cuenta', self::HOLDER_MAX_LENGTH);

        if ($data['cbu'] === '') {
            $errors['cbu'] = 'Ingresá el CBU de la cuenta.';
        } elseif (preg_match('/^[0-9]{' . self::CBU_LENGTH . '}$/', $data['cbu']) !== 1) {
            $errors['cbu'] = sprintf('El CBU debe tener exactamente %d dígitos numéricos.', self::CBU_LENGTH);
        }

        if ($data['alias'] !== ''
            && preg_match('/^[A-Za-z0-9.\-]{' . self::ALIAS_MIN_LENGTH . ',' . self::ALIAS_MAX_LENGTH . '}$/', $data['alias']) !== 1
        ) {
            $errors['alias'] = sprintf(
                'El alias debe tener entre %d y %d caracteres: letras, números, puntos o guiones.',
                self::ALIAS_MIN_LENGTH,
                self::ALIAS_MAX_LENGTH
            );
        }

        return $errors;
    }

    /**
     * Creates or replaces the account of an owner with data already validated. Returns false when it could not be
     * stored; the reason is logged without the bank data.
     *
     * @param array{bank_name: string, account_holder: string, cbu: string, alias: string} $data
     */
    public function saveForOwner(int $ownerId, array $data): bool
    {
        $row = [
            'bank_name'      => $data['bank_name'],
            'account_holder' => $data['account_holder'],
            'cbu'            => $data['cbu'],
            'alias'          => $data['alias'] !== '' ? $data['alias'] : null,
        ];

        try {
            $existing = $this->findForOwner($ownerId);

            if ($existing !== null) {
                return $this->update((int) $existing['id'], $row) !== false;
            }

            return $this->insert(['user_id' => $ownerId] + $row, false) !== false;
        } catch (Throwable $e) {
            // Only the error code: the message of a failed statement may carry the CBU.
            log_message('error', 'Failed to save the payout account of owner {id} (error {code}).', [
                'id'   => $ownerId,
                'code' => $e->getCode(),
            ]);

            return false;
        }
    }

    /**
     * Hides every digit of a CBU but the last four, e.g. "•••• 1042", for the places where it is listed.
     */
    public static function maskCbu(string $cbu): string
    {
        return '•••• ' . substr($cbu, -4);
    }

    /**
     * Groups a CBU as the banks print it: the bank block (8 digits) and the account block (14), e.g.
     * "00701822 30004018291042".
     */
    public static function formatCbu(string $cbu): string
    {
        return strlen($cbu) === self::CBU_LENGTH ? substr($cbu, 0, 8) . ' ' . substr($cbu, 8) : $cbu;
    }
}
