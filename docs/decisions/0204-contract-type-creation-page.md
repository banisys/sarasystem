# 0204 — Dedicated contract type create and edit pages

- **Date:** 2026-12-07
- **Status:** accepted

## Context

Staff write the contract template and insert merge tags when creating a contract type. The list previously opened this form in a modal.

## Options considered

- Keep the form in the list's create modal.
- Open the form on a dedicated resource page with a direct URL.

## Decision

«ایجاد نوع قرارداد» opens [CreateContractType](../../Modules/Contract/app/Filament/Resources/ContractTypes/Pages/CreateContractType.php) at `/cpadmin/{tenant}/contract-types/create` in the current tab. The page uses the existing form and the primary tenant's contract type permissions. Saving returns to the list. The option to save and create another keeps the creation page open.

## Consequences

The create page supports bookmarks and reloads through its direct URL. Old create-modal references expire on reload.

## Update 2026-12-07

The row action «ویرایش» now opens [EditContractType](../../Modules/Contract/app/Filament/Resources/ContractTypes/Pages/EditContractType.php) at `/cpadmin/{tenant}/contract-types/{record}/edit` in the current tab. The edit page uses the same form as creation, requires permission to update the type in the primary tenant, and returns to the list after saving. Field customization is available from the row action «فیلدهای قرارداد».
