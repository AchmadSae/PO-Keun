import React from "react";
import { Head, Link, useForm } from "@inertiajs/react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { IconArrowLeft, IconBuildingStore, IconDeviceFloppy } from "@tabler/icons-react";
import Input from "@/Components/Dashboard/Input";
import Checkbox from "@/Components/Dashboard/Checkbox";
import toast from "react-hot-toast";

export default function OutletForm({ outlet, users = [], profiles = [] }) {
    const editing = Boolean(outlet);
    const { data, setData, post, put, errors, processing } = useForm({
        code: outlet?.code ?? "",
        name: outlet?.name ?? "",
        address: outlet?.address ?? "",
        phone: outlet?.phone ?? "",
        business_profile: outlet?.business_profile ?? "",
        active: outlet?.active ?? true,
        user_ids: outlet?.user_ids ?? [],
    });

    const toggleUser = (id) => {
        setData(
            "user_ids",
            data.user_ids.includes(id) ? data.user_ids.filter((userId) => userId !== id) : [...data.user_ids, id]
        );
    };

    const submit = (e) => {
        e.preventDefault();
        const options = { onError: () => toast.error("Periksa kembali isian outlet") };
        editing ? put(route("outlets.update", outlet.id), options) : post(route("outlets.store"), options);
    };

    return (
        <>
            <Head title={editing ? "Edit Outlet" : "Tambah Outlet"} />

            <div className="mb-6">
                <Link
                    href={route("outlets.index")}
                    className="inline-flex items-center gap-2 text-sm text-slate-500 hover:text-primary-600 mb-3"
                >
                    <IconArrowLeft size={16} />
                    Kembali ke Outlet
                </Link>
                <h1 className="text-2xl font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <IconBuildingStore size={28} className="text-primary-500" />
                    {editing ? `Edit ${outlet.name}` : "Tambah Outlet"}
                </h1>
            </div>

            <form onSubmit={submit} className="max-w-2xl space-y-6">
                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <Input label="Kode" value={data.code} onChange={(e) => setData("code", e.target.value)} errors={errors.code} />
                    <Input label="Nama" value={data.name} onChange={(e) => setData("name", e.target.value)} errors={errors.name} />
                    <Input label="Telepon" value={data.phone} onChange={(e) => setData("phone", e.target.value)} errors={errors.phone} />
                    <div>
                        <label className="block text-sm font-medium text-slate-700 dark:text-slate-300 mb-2">Profil bisnis</label>
                        <select
                            value={data.business_profile}
                            onChange={(e) => setData("business_profile", e.target.value)}
                            className="w-full rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 text-sm"
                        >
                            <option value="">Ikut profil tenant</option>
                            {profiles.map((profile) => (
                                <option key={profile} value={profile}>
                                    {profile}
                                </option>
                            ))}
                        </select>
                        {errors.business_profile && <p className="text-xs text-danger-500 mt-1">{errors.business_profile}</p>}
                    </div>
                    <div className="md:col-span-2">
                        <Input label="Alamat" value={data.address} onChange={(e) => setData("address", e.target.value)} errors={errors.address} />
                    </div>
                    <label className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                        <Checkbox
                            checked={data.active}
                            disabled={outlet?.is_default}
                            onChange={(e) => setData("active", e.target.checked)}
                        />
                        Aktif
                    </label>
                    {errors.active && <p className="text-xs text-danger-500">{errors.active}</p>}
                </div>

                <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6">
                    <h3 className="text-sm font-semibold text-slate-700 dark:text-slate-300 mb-1">Pengguna dengan akses</h3>
                    <p className="text-xs text-slate-500 mb-4">
                        Pengguna tanpa penugasan outlet hanya bisa memakai outlet default. Super admin bisa memakai semua outlet.
                    </p>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-2">
                        {users.map((user) => (
                            <label key={user.id} className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                                <Checkbox checked={data.user_ids.includes(user.id)} onChange={() => toggleUser(user.id)} />
                                <span>
                                    {user.name} <span className="text-slate-400">({user.email})</span>
                                </span>
                            </label>
                        ))}
                    </div>
                </div>

                {editing && outlet.profile_histories?.length > 0 && (
                    <div className="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6">
                        <h3 className="text-sm font-semibold text-slate-700 dark:text-slate-300 mb-3">Riwayat profil</h3>
                        <ul className="space-y-1 text-sm text-slate-600 dark:text-slate-400">
                            {outlet.profile_histories.map((history, i) => (
                                <li key={i}>
                                    {history.from_profile ?? "tenant"} → {history.to_profile ?? "tenant"} oleh {history.changed_by ?? "-"}
                                    {history.changed_at ? ` (${new Date(history.changed_at).toLocaleString("id-ID")})` : ""}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <div className="flex justify-end gap-3">
                    <Link
                        href={route("outlets.index")}
                        className="px-5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 font-medium"
                    >
                        Batal
                    </Link>
                    <button
                        type="submit"
                        disabled={processing}
                        className="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-primary-500 hover:bg-primary-600 text-white font-medium disabled:opacity-50"
                    >
                        <IconDeviceFloppy size={18} />
                        {processing ? "Menyimpan..." : "Simpan"}
                    </button>
                </div>
            </form>
        </>
    );
}

OutletForm.layout = (page) => <DashboardLayout children={page} />;
