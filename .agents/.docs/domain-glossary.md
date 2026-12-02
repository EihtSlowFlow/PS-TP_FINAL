# Domain Glossary (Optional)

This glossary is retained from the original skills document. Load it only when the repository actually works on **InmoGestión** or the concepts listed below; it is not a general PHP/CodeIgniter rule.

| Concept | Code identifier | Suggested table / entity |
|---|---|---|
| User / Person | `User` | `users` / `UserModel` |
| Property / Real estate | `Property` | `properties` / `PropertyModel` |
| Rental agreement | `Contract` / `Lease` | `contracts` / `ContractModel` |
| Rental installment | `Installment` | `installments` / `InstallmentModel` |
| Payment / Receipt | `Payment` / `Receipt` | `payments` / `PaymentModel` |
| Owner settlement | `Settlement` | `settlements` / `SettlementModel` |
| Notification / Alert | `Notification` | `notifications` / `NotificationModel` |
| Roles | `admin`, `employee`, `owner`, `tenant` | `roles.name` |
| Visitor (*visitante*): anyone browsing without a session; sees only active, approved properties (HU-28, HU-29) | — (no role) | — |
| Rental request (*solicitud de alquiler*): a tenant asks to rent a property; `pending`, `approved`, `rejected` or `cancelled`; one pending per tenant and property (HU-30, HU-31) | `RentalRequest` | `rental_requests` / `RentalRequestModel` |
| Property review (*revisión del inmueble*): approval of a property an owner publishes; independent from the commercial `status` (HU-32, HU-33) | `approval_status` (`pending`, `approved`, `rejected`) | `properties.approval_status`, `submitted_by`, `rejection_reason` |
| Property photo (*foto del inmueble*) | `PropertyImage` | `property_images` / `PropertyImageModel` |
| Payout account (*datos de cobro*): the bank account where an owner receives settlements; one per owner, CBU of 22 digits, optional alias of 6 to 20 characters (HU-35) | `OwnerPayoutAccount` | `owner_payout_accounts` / `OwnerPayoutAccountModel` |

This table is illustrative. Verify the real schema and the project's actual ubiquitous language before creating or renaming identifiers.
