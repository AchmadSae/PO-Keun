import { usePage } from "@inertiajs/react";

/**
 * Capability check for the current tenant (ADR-0003). Capabilities come from the
 * business profile and plan; super-admin does NOT bypass them (unlike permissions).
 * The backend enforces the same codes with the `capability` route middleware.
 */
export default function useCapabilities() {
    const { capabilities = [] } = usePage().props;

    const hasCapability = (code) => !code || capabilities.includes(code);

    return { capabilities, hasCapability };
}
