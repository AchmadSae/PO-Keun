import { usePage } from "@inertiajs/react";

const PROFILE_LABELS = { fnb: "F&B", retail_store: "Retail" };

const selectClass =
    "w-full h-11 px-4 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-sm text-slate-800 dark:text-slate-200 focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 transition-all";

/**
 * Report filters shared by every report (P3-08, ADR-0004): the outlet the report covers
 * (current outlet, or every outlet for super-admin) and the business profile at checkout.
 */
export default function ReportScopeFilter({ data, onChange, options }) {
    const { currentOutlet } = usePage().props;
    const profiles = options?.profiles ?? [];

    return (
        <>
            {options?.can_see_all_outlets && (
                <div>
                    <label className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-2">
                        Outlet
                    </label>
                    <select
                        value={data.outlet ?? ""}
                        onChange={(e) => onChange("outlet", e.target.value)}
                        className={selectClass}
                    >
                        <option value="">
                            {currentOutlet?.name
                                ? `Outlet aktif (${currentOutlet.name})`
                                : "Outlet aktif"}
                        </option>
                        <option value="all">Semua outlet</option>
                    </select>
                </div>
            )}
            {profiles.length > 1 && (
                <div>
                    <label className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-2">
                        Profil Bisnis
                    </label>
                    <select
                        value={data.business_profile ?? ""}
                        onChange={(e) =>
                            onChange("business_profile", e.target.value)
                        }
                        className={selectClass}
                    >
                        <option value="">Semua profil</option>
                        {profiles.map((profile) => (
                            <option key={profile} value={profile}>
                                {PROFILE_LABELS[profile] ?? profile}
                            </option>
                        ))}
                    </select>
                </div>
            )}
        </>
    );
}
