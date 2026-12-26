import { Head, Link, router, usePage } from "@inertiajs/react";

const statusClass = {
    active: "bg-success-100 text-success-700",
    provisioning: "bg-warning-100 text-warning-700",
    suspended: "bg-danger-100 text-danger-700",
    failed: "bg-danger-100 text-danger-700",
};

const healthClass = {
    ok: "bg-success-100 text-success-700",
    warn: "bg-warning-100 text-warning-700",
    fail: "bg-danger-100 text-danger-700",
};

const backupLabel = { ok: "Segar", stale: "Basi", missing: "Belum ada", failed: "Terakhir gagal" };
const backupClass = { ok: healthClass.ok, stale: healthClass.fail, missing: healthClass.fail, failed: healthClass.warn };

function formatBackup(backup) {
    if (!backup) return "-";
    const parts = [];
    if (backup.finished_at) parts.push(new Date(backup.finished_at).toLocaleString("id-ID"));
    if (backup.size_bytes) parts.push(`${(backup.size_bytes / 1024 / 1024).toFixed(1)} MB`);
    return parts.join(" · ");
}

export default function Tenants({ tenants, orphanRuns, health = [], centralBackup = null }) {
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
                            <Link href={route("platform.audit.index")} className="text-primary-600 hover:underline">
                                Audit
                            </Link>
                            <span>{platform?.user?.email}</span>
                            <button onClick={() => router.post(route("platform.logout"))} className="text-primary-600 hover:underline">
                                Keluar
                            </button>
                        </div>
                    </div>

                    <div className="mb-6 bg-white dark:bg-slate-900 rounded-xl shadow p-4">
                        <h2 className="text-sm font-semibold text-slate-900 dark:text-white mb-3">Kesehatan operasional</h2>
                        <ul className="space-y-2 text-sm">
                            {health.map((check) => (
                                <li key={check.key} className="flex items-start gap-3">
                                    <span className={`px-2 py-0.5 rounded-full text-xs ${healthClass[check.status]}`}>{check.status}</span>
                                    <span className="text-slate-700 dark:text-slate-300">
                                        <span className="font-mono text-xs text-slate-500">{check.key}</span> {check.message}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        <p className="mt-3 text-xs text-slate-500">
                            Backup database pusat: {centralBackup ? `${backupLabel[centralBackup.status]} · ${formatBackup(centralBackup)}` : "-"}
                        </p>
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
                                    <th className="p-3">Backup terakhir</th>
                                </tr>
                            </thead>
                            <tbody>
                                {tenants.length === 0 && (
                                    <tr>
                                        <td colSpan={7} className="p-6 text-center text-slate-500">
                                            Belum ada tenant. Buat dengan <code>php artisan tenant:create</code>.
                                        </td>
                                    </tr>
                                )}
                                {tenants.map((t) => (
                                    <tr key={t.id} className="border-b border-slate-100 dark:border-slate-800">
                                        <td className="p-3 font-mono">
                                            {t.id}
                                            <Link href={route("platform.audit.index", { tenant: t.id })} className="ml-2 text-xs font-sans text-primary-600 hover:underline">
                                                audit
                                            </Link>
                                        </td>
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
                                        <td className="p-3 text-slate-600">
                                            {t.backup ? (
                                                <>
                                                    <span className={`px-2 py-0.5 rounded-full text-xs ${backupClass[t.backup.status]}`}>
                                                        {backupLabel[t.backup.status]}
                                                    </span>{" "}
                                                    <span className="text-xs">{formatBackup(t.backup)}</span>
                                                    {t.backup.verified_at && (
                                                        <span className="block text-xs text-slate-500">
                                                            Restore teruji {new Date(t.backup.verified_at).toLocaleDateString("id-ID")}
                                                        </span>
                                                    )}
                                                    {t.backup.error && <span className="block text-xs text-danger-600">{t.backup.error}</span>}
                                                </>
                                            ) : (
                                                "-"
                                            )}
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
