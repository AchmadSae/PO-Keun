import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head, useForm, router } from "@inertiajs/react";
import { IconCalendarPlus, IconDatabaseOff } from "@tabler/icons-react";
import { useAuthorization } from "@/Utils/authorization";

const STATUS_LABEL = { booked: "Dipesan", seated: "Duduk", cancelled: "Dibatalkan", no_show: "Tidak Datang" };

const STATUS_BADGE = {
    booked: "bg-primary-50 text-primary-600 dark:bg-primary-900/50 dark:text-primary-400",
    seated: "bg-success-50 text-success-600 dark:bg-success-900/50 dark:text-success-400",
    cancelled: "bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400",
    no_show: "bg-danger-50 text-danger-600 dark:bg-danger-900/50 dark:text-danger-400",
};

const NEXT_STATUS = [
    { status: "seated", label: "Duduk", className: "bg-success-500 hover:bg-success-600 text-white" },
    { status: "no_show", label: "Tidak Datang", className: "bg-danger-100 hover:bg-danger-200 text-danger-600" },
    { status: "cancelled", label: "Batalkan", className: "bg-slate-100 hover:bg-slate-200 text-slate-600" },
];

export default function Index({ reservations, tables }) {
    const { can } = useAuthorization();
    const canCreate = can("reservations-create");
    const canUpdate = can("reservations-update");

    const { data, setData, post, processing, errors, reset } = useForm({
        table_id: "",
        customer_name: "",
        phone: "",
        party_size: 2,
        reserved_at: "",
    });

    const submit = (e) => {
        e.preventDefault();
        post(route("reservations.store"), { onSuccess: () => reset() });
    };

    const changeStatus = (reservation, status) => {
        router.patch(route("reservations.status.update", reservation.id), { status });
    };

    return (
        <>
            <Head title="Reservasi" />

            <div className="mb-6">
                <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Reservasi</h1>
                <p className="text-sm text-slate-500 dark:text-slate-400">{reservations.length} reservasi</p>
            </div>

            {canCreate && (
                <form
                    onSubmit={submit}
                    className="mb-6 grid grid-cols-1 gap-3 rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900 sm:grid-cols-2 lg:grid-cols-5"
                >
                    <div>
                        <label className="mb-1 block text-xs font-medium text-slate-500">Meja</label>
                        <select
                            value={data.table_id}
                            onChange={(e) => setData("table_id", e.target.value)}
                            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        >
                            <option value="">Pilih meja</option>
                            {tables.map((table) => (
                                <option key={table.id} value={table.id}>
                                    {table.name}
                                </option>
                            ))}
                        </select>
                        {errors.table_id && <p className="mt-1 text-xs text-danger-500">{errors.table_id}</p>}
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-medium text-slate-500">Nama</label>
                        <input
                            value={data.customer_name}
                            onChange={(e) => setData("customer_name", e.target.value)}
                            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                        {errors.customer_name && <p className="mt-1 text-xs text-danger-500">{errors.customer_name}</p>}
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-medium text-slate-500">Telepon</label>
                        <input
                            value={data.phone}
                            onChange={(e) => setData("phone", e.target.value)}
                            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                        {errors.phone && <p className="mt-1 text-xs text-danger-500">{errors.phone}</p>}
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-medium text-slate-500">Jumlah Orang</label>
                        <input
                            type="number"
                            min={1}
                            value={data.party_size}
                            onChange={(e) => setData("party_size", e.target.value)}
                            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                        {errors.party_size && <p className="mt-1 text-xs text-danger-500">{errors.party_size}</p>}
                    </div>
                    <div>
                        <label className="mb-1 block text-xs font-medium text-slate-500">Waktu</label>
                        <input
                            type="datetime-local"
                            value={data.reserved_at}
                            onChange={(e) => setData("reserved_at", e.target.value)}
                            className="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                        {errors.reserved_at && <p className="mt-1 text-xs text-danger-500">{errors.reserved_at}</p>}
                    </div>
                    <div className="sm:col-span-2 lg:col-span-5">
                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex items-center gap-2 rounded-xl bg-primary-500 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-primary-600 disabled:opacity-50"
                        >
                            <IconCalendarPlus size={18} strokeWidth={1.5} /> Buat Reservasi
                        </button>
                    </div>
                </form>
            )}

            {reservations.length > 0 ? (
                <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                            <tr>
                                <th className="px-4 py-3">Waktu</th>
                                <th className="px-4 py-3">Meja</th>
                                <th className="px-4 py-3">Nama</th>
                                <th className="px-4 py-3">Telepon</th>
                                <th className="px-4 py-3">Orang</th>
                                <th className="px-4 py-3">Status</th>
                                <th className="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody>
                            {reservations.map((reservation) => (
                                <tr key={reservation.id} className="border-t border-slate-100 dark:border-slate-800">
                                    <td className="px-4 py-3">{new Date(reservation.reserved_at).toLocaleString("id-ID")}</td>
                                    <td className="px-4 py-3">{reservation.table?.name}</td>
                                    <td className="px-4 py-3">{reservation.customer_name}</td>
                                    <td className="px-4 py-3">{reservation.phone}</td>
                                    <td className="px-4 py-3">{reservation.party_size}</td>
                                    <td className="px-4 py-3">
                                        <span className={`rounded-full px-2 py-1 text-xs font-medium ${STATUS_BADGE[reservation.status]}`}>
                                            {STATUS_LABEL[reservation.status]}
                                        </span>
                                    </td>
                                    <td className="px-4 py-3">
                                        {canUpdate && reservation.status === "booked" && (
                                            <div className="flex flex-wrap gap-2">
                                                {NEXT_STATUS.map((action) => (
                                                    <button
                                                        key={action.status}
                                                        type="button"
                                                        onClick={() => changeStatus(reservation, action.status)}
                                                        className={`rounded-lg px-2 py-1 text-xs font-medium transition ${action.className}`}
                                                    >
                                                        {action.label}
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <div className="flex flex-col items-center justify-center rounded-2xl border border-slate-200 bg-white py-16 dark:border-slate-800 dark:bg-slate-900">
                    <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-slate-100 dark:bg-slate-800">
                        <IconDatabaseOff size={32} className="text-slate-400" strokeWidth={1.5} />
                    </div>
                    <h3 className="mb-1 text-lg font-medium text-slate-800 dark:text-slate-200">Belum Ada Reservasi</h3>
                </div>
            )}
        </>
    );
}

Index.layout = (page) => <DashboardLayout children={page} />;
