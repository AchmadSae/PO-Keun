import { useEffect, useRef, useState } from "react";
import DashboardLayout from "@/Layouts/DashboardLayout";
import { Head } from "@inertiajs/react";
import { IconClockHour2, IconDatabaseOff } from "@tabler/icons-react";

const POLL_INTERVAL_MS = 5000;

const NEXT_STATUS = {
    queued: [
        { status: "preparing", label: "Mulai Masak", className: "bg-primary-500 hover:bg-primary-600 text-white" },
    ],
    preparing: [
        { status: "ready", label: "Siap Diambil", className: "bg-success-500 hover:bg-success-600 text-white" },
    ],
    ready: [
        { status: "served", label: "Sudah Diambil", className: "bg-slate-500 hover:bg-slate-600 text-white" },
    ],
};

const STATUS_BADGE = {
    queued: "bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300",
    preparing: "bg-warning-50 text-warning-600 dark:bg-warning-900/50 dark:text-warning-400",
    ready: "bg-success-50 text-success-600 dark:bg-success-900/50 dark:text-success-400",
};

const STATUS_LABEL = { queued: "Antre", preparing: "Diproses", ready: "Siap Diambil" };

const ORDER_TYPE_LABEL = { dine_in: "Makan di tempat", takeaway: "Bawa pulang" };

/**
 * Kitchen screen (P4-05): orders to prepare for the active outlet, oldest first, polling every
 * few seconds (no sockets). Changing a status here is what the public queue display (P4-04)
 * and order-status page (P4-03) read, since fnb_order_queues.status is the single source.
 */
export default function Index({ orders: initialOrders }) {
    const [orders, setOrders] = useState(initialOrders);
    const [updatingId, setUpdatingId] = useState(null);
    const timerRef = useRef(null);

    const refresh = async () => {
        try {
            const response = await window.axios.get(route("kitchen.data"));
            setOrders(response.data.data);
        } catch (e) {
            // keep showing the last known list; the next poll tries again
        }
    };

    useEffect(() => {
        let cancelled = false;

        async function poll() {
            await refresh();
            if (!cancelled) timerRef.current = setTimeout(poll, POLL_INTERVAL_MS);
        }

        timerRef.current = setTimeout(poll, POLL_INTERVAL_MS);

        return () => {
            cancelled = true;
            clearTimeout(timerRef.current);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const changeStatus = async (order, status) => {
        setUpdatingId(order.id);
        try {
            await window.axios.patch(route("kitchen.status.update", order.id), { status });
            await refresh();
        } finally {
            setUpdatingId(null);
        }
    };

    return (
        <>
            <Head title="Dapur" />

            <div className="mb-6">
                <h1 className="text-2xl font-bold text-slate-900 dark:text-white">Dapur</h1>
                <p className="text-sm text-slate-500 dark:text-slate-400">
                    {orders.length} pesanan sedang berjalan
                </p>
            </div>

            {orders.length > 0 ? (
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {orders.map((order) => (
                        <div
                            key={order.id}
                            className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900"
                        >
                            <div className="mb-3 flex items-center justify-between">
                                <span className="text-lg font-bold text-slate-900 dark:text-white">
                                    {order.queue_number}
                                </span>
                                <span
                                    className={`rounded-full px-2 py-1 text-xs font-medium ${STATUS_BADGE[order.status]}`}
                                >
                                    {STATUS_LABEL[order.status]}
                                </span>
                            </div>

                            <p className="mb-3 text-sm text-slate-500 dark:text-slate-400">
                                {[
                                    order.table && `Meja: ${order.table.name}`,
                                    ORDER_TYPE_LABEL[order.order_type],
                                    order.origin === "qr" ? "Pesanan QR" : "Kasir",
                                ]
                                    .filter(Boolean)
                                    .join(" · ")}
                            </p>

                            <ul className="mb-4 space-y-2">
                                {order.items.map((item, i) => (
                                    <li key={i} className="text-sm text-slate-700 dark:text-slate-300">
                                        <span className="font-medium">{item.qty}x</span> {item.product_title}
                                        {item.modifiers.length > 0 && (
                                            <ul className="ml-5 mt-1 list-disc text-xs text-slate-500 dark:text-slate-400">
                                                {item.modifiers.map((modifier, j) => (
                                                    <li key={j}>
                                                        {modifier.group_name}: {modifier.modifier_name}
                                                        {modifier.qty > 1 ? ` x${modifier.qty}` : ""}
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                        {item.note && (
                                            <p className="ml-5 mt-1 text-xs font-medium text-warning-600 dark:text-warning-400">
                                                Catatan: {item.note}
                                            </p>
                                        )}
                                    </li>
                                ))}
                            </ul>

                            <div className="flex flex-wrap gap-2">
                                {(NEXT_STATUS[order.status] || []).map((action) => (
                                    <button
                                        key={action.status}
                                        type="button"
                                        disabled={updatingId === order.id}
                                        onClick={() => changeStatus(order, action.status)}
                                        className={`rounded-xl px-3 py-2 text-sm font-medium transition disabled:opacity-50 ${action.className}`}
                                    >
                                        {action.label}
                                    </button>
                                ))}
                                <button
                                    type="button"
                                    disabled={updatingId === order.id}
                                    onClick={() => changeStatus(order, "cancelled")}
                                    className="rounded-xl border border-danger-200 bg-danger-50 px-3 py-2 text-sm font-medium text-danger-600 transition hover:bg-danger-100 disabled:opacity-50 dark:border-danger-800 dark:bg-danger-900/50 dark:text-danger-400"
                                >
                                    Batalkan
                                </button>
                            </div>
                        </div>
                    ))}
                </div>
            ) : (
                <div className="flex flex-col items-center justify-center rounded-2xl border border-slate-200 bg-white py-16 dark:border-slate-800 dark:bg-slate-900">
                    <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-slate-100 dark:bg-slate-800">
                        <IconDatabaseOff size={32} className="text-slate-400" strokeWidth={1.5} />
                    </div>
                    <h3 className="mb-1 text-lg font-medium text-slate-800 dark:text-slate-200">
                        Belum Ada Pesanan
                    </h3>
                    <p className="flex items-center gap-1 text-sm text-slate-500 dark:text-slate-400">
                        <IconClockHour2 size={16} /> Layar ini memuat ulang otomatis tiap beberapa detik
                    </p>
                </div>
            )}
        </>
    );
}

Index.layout = (page) => <DashboardLayout children={page} />;
