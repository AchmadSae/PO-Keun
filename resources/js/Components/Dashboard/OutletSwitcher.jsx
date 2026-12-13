import React from "react";
import { router, usePage } from "@inertiajs/react";
import { IconBuildingStore } from "@tabler/icons-react";

/**
 * Shows the outlet the dashboard works in (ADR-0004) and lets the user switch to
 * another outlet they can access. Hidden while a cashier shift is open: the shift
 * decides the outlet until it is closed.
 */
export default function OutletSwitcher() {
    const { outlets = [], currentOutlet, activeCashierShift } = usePage().props;

    if (!currentOutlet) {
        return null;
    }

    const locked = Boolean(activeCashierShift) || outlets.length < 2;

    if (locked) {
        return (
            <div
                className="hidden sm:flex items-center gap-2 px-3 py-2 rounded-xl text-sm text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800"
                title={activeCashierShift ? "Outlet mengikuti shift kasir yang sedang dibuka" : "Outlet"}
            >
                <IconBuildingStore size={18} strokeWidth={1.5} />
                <span className="font-medium">{currentOutlet.name}</span>
            </div>
        );
    }

    return (
        <label className="hidden sm:flex items-center gap-2 px-3 py-1.5 rounded-xl text-sm text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800">
            <IconBuildingStore size={18} strokeWidth={1.5} />
            <span className="sr-only">Outlet</span>
            <select
                value={currentOutlet.id}
                onChange={(e) =>
                    router.post(
                        route("outlets.switch"),
                        { outlet_id: Number(e.target.value) },
                        { preserveScroll: true }
                    )
                }
                className="bg-transparent border-0 py-0.5 pl-0 pr-7 text-sm font-medium focus:ring-0"
            >
                {outlets.map((outlet) => (
                    <option key={outlet.id} value={outlet.id}>
                        {outlet.name}
                    </option>
                ))}
            </select>
        </label>
    );
}
