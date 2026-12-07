# 0204 — Dedicated contract type creation page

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

The create page supports bookmarks and reloads through its direct URL. Old create-modal references expire on reload. Editing and field customization still open from the list.
