import { Head, router, usePage } from "@inertiajs/react";

const statusClass = {
    active: "bg-success-100 text-success-700",
    provisioning: "bg-warning-100 text-warning-700",
    suspended: "bg-danger-100 text-danger-700",
    failed: "bg-danger-100 text-danger-700",
};

export default function Tenants({ tenants, orphanRuns }) {
    const { platform } = usePage().props;

    return (
        <>
            <Head title="Tenant" />
            <div className="min-h-screen bg-slate-50 dark:bg-slate-950 p-6">
                <div className="max-w-6xl mx-auto">
                    <div className="flex items-center justify-between mb-6">
                        <div>
                            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Tenant</h1>
                            <p className="text-sm text-slate-500">Data metadata central saja; data operasional tetap di database tenant.</p>
                        </div>
                        <div className="flex items-center gap-3 text-sm text-slate-600 dark:text-slate-400">
                            <span>{platform?.user?.email}</span>
                            <button onClick={() => router.post(route("platform.logout"))} className="text-primary-600 hover:underline">
                                Keluar
                            </button>
                        </div>
                    </div>

                    <div className="overflow-x-auto bg-white dark:bg-slate-900 rounded-xl shadow">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-slate-500 border-b border-slate-200 dark:border-slate-800">
                                <tr>
                                    <th className="p-3">Slug</th>
                                    <th className="p-3">Nama</th>
                                    <th className="p-3">Domain</th>
                                    <th className="p-3">Profile</th>
                                    <th className="p-3">Status</th>
                                    <th className="p-3">Provisioning</th>
                                </tr>
                            </thead>
                            <tbody>
                                {tenants.length === 0 && (
                                    <tr>
                                        <td colSpan={6} className="p-6 text-center text-slate-500">
                                            Belum ada tenant. Buat dengan <code>php artisan tenant:create</code>.
                                        </td>
                                    </tr>
                                )}
                                {tenants.map((t) => (
                                    <tr key={t.id} className="border-b border-slate-100 dark:border-slate-800">
                                        <td className="p-3 font-mono">{t.id}</td>
                                        <td className="p-3">{t.name}</td>
                                        <td className="p-3">{t.domains.join(", ")}</td>
                                        <td className="p-3">{t.business_profile ?? "-"}</td>
                                        <td className="p-3">
                                            <span className={`px-2 py-0.5 rounded-full text-xs ${statusClass[t.status] ?? "bg-slate-100 text-slate-700"}`}>
                                                {t.status}
                                            </span>
                                        </td>
                                        <td className="p-3 text-slate-600">
                                            {t.provisioning
                                                ? `${t.provisioning.status} · ${t.provisioning.last_step ?? "-"}${t.provisioning.error_code ? ` · ${t.provisioning.error_code}` : ""}`
                                                : "-"}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {orphanRuns.length > 0 && (
                        <div className="mt-6 text-sm text-slate-600">
                            <h2 className="font-semibold mb-2">Provisioning yang gagal sebelum tenant tercatat</h2>
                            <ul className="list-disc pl-5">
                                {orphanRuns.map((r) => (
                                    <li key={r.tenant_id}>
                                        <span className="font-mono">{r.tenant_id}</span> — {r.status} ({r.error_code ?? "-"}); lanjutkan dengan{" "}
                                        <code>php artisan tenant:create --resume {r.tenant_id}</code>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
