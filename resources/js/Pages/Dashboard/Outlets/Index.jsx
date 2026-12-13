import React, { useEffect } from "react";
import { Head, Link, router, usePage } from "@inertiajs/react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { IconBuildingStore, IconPencil, IconPlus, IconTrash } from "@tabler/icons-react";
import toast from "react-hot-toast";
import { useAuthorization } from "@/Utils/authorization";

export default function OutletsIndex({ outlets = [] }) {
    const { flash, errors } = usePage().props;
    const { can } = useAuthorization();

    useEffect(() => {
        if (flash?.success) toast.success(flash.success);
        if (flash?.error) toast.error(flash.error);
    }, [flash]);

    useEffect(() => {
        if (errors?.outlet) toast.error(errors.outlet);
    }, [errors]);

    const remove = (outlet) => {
        if (!confirm(`Hapus outlet ${outlet.name}?`)) return;
        router.delete(route("outlets.destroy", outlet.id), { preserveScroll: true });
    };

    return (
        <>
            <Head title="Outlet" />

            <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <IconBuildingStore size={28} className="text-primary-500" />
                        Outlet
                    </h1>
                    <p className="text-sm text-slate-500 mt-1">
                        Shift, stok, dan transaksi tercatat per outlet.
                    </p>
                </div>
                {can("outlets-create") && (
                    <Link
                        href={route("outlets.create")}
                        className="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-primary-500 hover:bg-primary-600 text-white font-medium"
                    >
                        <IconPlus size={18} />
                        Tambah Outlet
                    </Link>
                )}
            </div>

            <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 overflow-x-auto">
                <table className="w-full text-sm">
                    <thead className="bg-slate-50 dark:bg-slate-800/50 text-slate-500">
                        <tr>
                            <th className="px-4 py-3 text-left font-medium">Kode</th>
                            <th className="px-4 py-3 text-left font-medium">Nama</th>
                            <th className="px-4 py-3 text-left font-medium">Profil</th>
                            <th className="px-4 py-3 text-left font-medium">Pengguna</th>
                            <th className="px-4 py-3 text-left font-medium">Status</th>
                            <th className="px-4 py-3" />
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100 dark:divide-slate-800">
                        {outlets.map((outlet) => (
                            <tr key={outlet.id}>
                                <td className="px-4 py-3 font-mono text-slate-700 dark:text-slate-300">{outlet.code}</td>
                                <td className="px-4 py-3 text-slate-800 dark:text-slate-200">
                                    {outlet.name}
                                    {outlet.is_default && (
                                        <span className="ml-2 px-2 py-0.5 rounded-full text-xs bg-primary-50 text-primary-700 dark:bg-primary-950/50 dark:text-primary-300">
                                            Default
                                        </span>
                                    )}
                                </td>
                                <td className="px-4 py-3 text-slate-600 dark:text-slate-400">
                                    {outlet.business_profile ?? "Ikut tenant"}
                                </td>
                                <td className="px-4 py-3 text-slate-600 dark:text-slate-400">{outlet.users_count}</td>
                                <td className="px-4 py-3">
                                    <span
                                        className={`px-2 py-0.5 rounded-full text-xs ${
                                            outlet.active
                                                ? "bg-success-50 text-success-700 dark:bg-success-950/50 dark:text-success-300"
                                                : "bg-slate-100 text-slate-500 dark:bg-slate-800"
                                        }`}
                                    >
                                        {outlet.active ? "Aktif" : "Nonaktif"}
                                    </span>
                                </td>
                                <td className="px-4 py-3">
                                    <div className="flex justify-end gap-2">
                                        {can("outlets-update") && (
                                            <Link
                                                href={route("outlets.edit", outlet.id)}
                                                className="p-2 rounded-lg text-slate-500 hover:text-primary-600 hover:bg-slate-100 dark:hover:bg-slate-800"
                                                title="Edit"
                                            >
                                                <IconPencil size={16} />
                                            </Link>
                                        )}
                                        {can("outlets-delete") && !outlet.is_default && (
                                            <button
                                                type="button"
                                                onClick={() => remove(outlet)}
                                                className="p-2 rounded-lg text-slate-500 hover:text-danger-600 hover:bg-slate-100 dark:hover:bg-slate-800"
                                                title="Hapus"
                                            >
                                                <IconTrash size={16} />
                                            </button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </>
    );
}

OutletsIndex.layout = (page) => <DashboardLayout children={page} />;
