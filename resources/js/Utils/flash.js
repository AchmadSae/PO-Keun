import { router } from "@inertiajs/react";
import toast from "react-hot-toast";

// One toast per kind: a newer message replaces the previous one instead of stacking.
export const FLASH_SUCCESS_ID = "flash-success";
export const FLASH_ERROR_ID = "flash-error";

function showFlash(page) {
    const { success, error } = page?.props?.flash ?? {};

    if (success) toast.success(success, { id: FLASH_SUCCESS_ID });
    if (error) toast.error(error, { id: FLASH_ERROR_ID });
}

/**
 * The only place that shows server messages (`with('success')` / `with('error')`), for every
 * page. Pages must not toast them again. It listens to `success` and not to the page props, so
 * the browser's back button does not show an old message again; it runs before `onSuccess`.
 */
export function initFlash(initialPage) {
    const [navigation] = performance.getEntriesByType("navigation");
    if (navigation?.type !== "back_forward") showFlash(initialPage);

    router.on("success", (event) => showFlash(event.detail.page));
}
