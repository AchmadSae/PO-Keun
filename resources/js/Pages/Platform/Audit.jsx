import { useState } from "react";
import { Head, Link, router, usePage } from "@inertiajs/react";

const dateTime = new Intl.DateTimeFormat("id-ID", { dateStyle: "medium", timeStyle: "medium" });

const eventClass = (event) => {
    if (event.endsWith("failed") || event.includes("suspended")) return "bg-danger-100 text-danger-700";
    if (event.startsWith("platform.")) return "bg-slate-100 text-slate-700";
    return "bg-primary-100 text-primary-700";
};

export default function Audit({ events, filters, eventNames = [] }) {
    const { platform } = usePage().props;
    const [form, setForm] = useState(filters);

    const submit = (e) => {
        e.preventDefault();
        const query = Object.fromEntries(Object.entries(form).filter(([, value]) => value !== ""));
        router.get(route("platform.audit.index"), query, { preserveState: true });
    };

    const reset = () => {
        setForm({ event: "", tenant: "", actor: "", from: "", to: "" });
        router.get(route("platform.audit.index"));
    };

    const set = (key) => (e) => setForm({ ...form, [key]: e.target.value });
    const input = "rounded-lg border border-slate-300 dark:border-slate-700 dark:bg-slate-900 px-3 py-1.5 text-sm";

    return (
        <>
            <Head title="Audit operator" />
            <div className="min-h-screen bg-slate-50 dark:bg-slate-950 p-6">
                <div className="max-w-6xl mx-auto">
                    <div className="flex items-center justify-between mb-6">
                        <div>
                            <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Audit operator</h1>
                            <p className="text-sm text-slate-500">
                                Catatan tindakan platform. Hanya bisa ditambah, tidak bisa diubah atau dihapus. Rahasia disamarkan.
                            </p>
                        </div>
                        <div className="flex items-center gap-4 text-sm text-slate-600 dark:text-slate-400">
                            <Link href={route("platform.tenants.index")} className="text-primary-600 hover:underline">
                                Tenant
                            </Link>
                            <span>{platform?.user?.email}</span>
                            <button onClick={() => router.post(route("platform.logout"))} className="text-primary-600 hover:underline">
                                Keluar
                            </button>
                        </div>
                    </div>

                    <form onSubmit={submit} className="mb-6 flex flex-wrap items-end gap-3 bg-white dark:bg-slate-900 rounded-xl shadow p-4">
                        <label className="text-xs text-slate-500">
                            Kejadian
                            <select value={form.event} onChange={set("event")} className={`${input} block mt-1`}>
                                <option value="">Semua</option>
                                {eventNames.map((name) => (
                                    <option key={name} value={name}>
                                        {name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label className="text-xs text-slate-500">
                            Tenant
                            <input value={form.tenant} onChange={set("tenant")} className={`${input} block mt-1 w-32`} placeholder="slug" />
                        </label>
                        <label className="text-xs text-slate-500">
                            Pelaku
                            <input value={form.actor} onChange={set("actor")} className={`${input} block mt-1 w-48`} placeholder="email atau user@host" />
                        </label>
                        <label className="text-xs text-slate-500">
                            Dari
                            <input type="date" value={form.from} onChange={set("from")} className={`${input} block mt-1`} />
                        </label>
                        <label className="text-xs text-slate-500">
                            Sampai
                            <input type="date" value={form.to} onChange={set("to")} className={`${input} block mt-1`} />
                        </label>
                        <button type="submit" className="rounded-lg bg-primary-600 px-4 py-1.5 text-sm text-white hover:bg-primary-700">
                            Terapkan
                        </button>
                        <button type="button" onClick={reset} className="text-sm text-slate-500 hover:underline">
                            Reset
                        </button>
                    </form>

                    <div className="overflow-x-auto bg-white dark:bg-slate-900 rounded-xl shadow">
                        <table className="min-w-full text-sm">
                            <thead className="text-left text-slate-500 border-b border-slate-200 dark:border-slate-800">
                                <tr>
                                    <th className="p-3">Waktu</th>
                                    <th className="p-3">Kejadian</th>
                                    <th className="p-3">Pelaku</th>
                                    <th className="p-3">Tenant</th>
                                    <th className="p-3">Rincian</th>
                                </tr>
                            </thead>
                            <tbody>
                                {events.data.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="p-6 text-center text-slate-500">
                                            Tidak ada catatan untuk filter ini.
                                        </td>
                                    </tr>
                                )}
                                {events.data.map((e) => (
                                    <tr key={e.id} className="border-b border-slate-100 dark:border-slate-800 align-top">
                                        <td className="p-3 whitespace-nowrap text-slate-600">{e.created_at ? dateTime.format(new Date(e.created_at)) : "-"}</td>
                                        <td className="p-3">
                                            <span className={`px-2 py-0.5 rounded-full text-xs font-mono ${eventClass(e.event)}`}>{e.event}</span>
                                        </td>
                                        <td className="p-3">
                                            {e.actor}
                                            {e.ip_address && <span className="block text-xs text-slate-400">{e.ip_address}</span>}
                                        </td>
                                        <td className="p-3 font-mono">{e.tenant_id ?? "-"}</td>
                                        <td className="p-3 font-mono text-xs text-slate-600 break-all">
                                            {e.context && Object.keys(e.context).length > 0 ? JSON.stringify(e.context) : "-"}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="mt-4 flex items-center justify-between text-sm text-slate-500">
                        <span>
                            {events.total} catatan · halaman {events.current_page} dari {events.last_page}
                        </span>
                        <div className="flex gap-3">
                            {events.prev_page_url && (
                                <Link href={events.prev_page_url} className="text-primary-600 hover:underline">
                                    Sebelumnya
                                </Link>
                            )}
                            {events.next_page_url && (
                                <Link href={events.next_page_url} className="text-primary-600 hover:underline">
                                    Berikutnya
                                </Link>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}
