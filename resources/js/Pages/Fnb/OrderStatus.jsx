import { useEffect, useRef, useState } from "react";
import { Head } from "@inertiajs/react";
import {
    IconAlertTriangle,
    IconCircleCheck,
    IconClock,
    IconLoader2,
    IconReceipt,
    IconX,
} from "@tabler/icons-react";

const formatPrice = (value = 0) =>
    Number(value || 0).toLocaleString("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    });

const POLL_INTERVAL_MS = 4000;

/**
 * Public order-status/receipt page (P4-03, no login). Polls by the order's opaque token while
 * it is still pending; once paid the same data renders as the receipt (outlet, items, modifiers,
 * total, queue number). A token that does not resolve to a transaction answers 404.
 */
export default function OrderStatus({ token }) {
    const [status, setStatus] = useState("loading"); // loading | error | ready
    const [order, setOrder] = useState(null);
    const timerRef = useRef(null);

    useEffect(() => {
        let cancelled = false;

        async function poll() {
            try {
                const response = await window.axios.get(`/api/order-status/${token}`);
                if (cancelled) return;

                setOrder(response.data.data);
                setStatus("ready");

                if (response.data.data.payment_status === "pending") {
                    timerRef.current = setTimeout(poll, POLL_INTERVAL_MS);
                }
            } catch (e) {
                if (cancelled) return;
                setStatus("error");
            }
        }

        poll();

        return () => {
            cancelled = true;
            clearTimeout(timerRef.current);
        };
    }, [token]);

    return (
        <>
            <Head title="Status Pesanan" />

            <div className="min-h-screen bg-slate-50 px-5 py-8">
                <div className="mx-auto max-w-md">
                    {status === "loading" && (
                        <div className="flex min-h-[60vh] items-center justify-center">
                            <IconLoader2 size={32} className="animate-spin text-primary-500" />
                        </div>
                    )}

                    {status === "error" && (
                        <div className="flex min-h-[60vh] flex-col items-center justify-center gap-3 text-center">
                            <IconAlertTriangle size={40} className="text-warning-500" />
                            <p className="text-slate-700">Pesanan tidak ditemukan.</p>
                        </div>
                    )}

                    {status === "ready" && order && (
                        <div className="space-y-5">
                            <div className="rounded-2xl bg-white p-5 text-center shadow-sm">
                                <StatusBadge status={order.payment_status} />
                                <p className="mt-3 text-sm text-slate-500">Invoice</p>
                                <p className="text-lg font-bold text-slate-900">{order.invoice}</p>
                                {order.queue_number && (
                                    <p className="mt-1 text-sm text-slate-500">
                                        Nomor antrean <span className="font-semibold text-slate-700">#{order.queue_number}</span>
                                    </p>
                                )}

                                {order.payment_status === "pending" && order.payment_url && (
                                    <a
                                        href={order.payment_url}
                                        className="mt-4 inline-flex items-center justify-center rounded-xl bg-primary-500 px-6 py-3 text-sm font-semibold text-white hover:bg-primary-600"
                                    >
                                        Lanjutkan Pembayaran
                                    </a>
                                )}
                                {order.payment_status === "pending" && (
                                    <p className="mt-3 text-xs text-slate-400">Halaman ini memperbarui diri secara otomatis.</p>
                                )}
                            </div>

                            {order.outlet && (
                                <div className="rounded-2xl bg-white p-5 shadow-sm">
                                    <p className="font-semibold text-slate-900">{order.outlet.name}</p>
                                    {order.outlet.address && <p className="text-sm text-slate-500">{order.outlet.address}</p>}
                                </div>
                            )}

                            <div className="rounded-2xl bg-white p-5 shadow-sm">
                                <p className="mb-3 flex items-center gap-2 text-sm font-semibold text-slate-700">
                                    <IconReceipt size={16} /> Rincian Pesanan
                                </p>
                                <div className="space-y-3">
                                    {order.items.map((item, idx) => (
                                        <div key={idx} className="flex justify-between gap-3 text-sm">
                                            <div className="min-w-0 flex-1">
                                                <p className="font-medium text-slate-900">
                                                    {item.qty}x {item.product_title}
                                                </p>
                                                {item.modifiers.length > 0 && (
                                                    <p className="text-xs text-slate-500">
                                                        {item.modifiers.map((m) => m.modifier_name).join(", ")}
                                                    </p>
                                                )}
                                            </div>
                                            <span className="shrink-0 font-semibold text-slate-900">{formatPrice(item.price)}</span>
                                        </div>
                                    ))}
                                </div>
                                <div className="mt-4 flex items-center justify-between border-t border-slate-100 pt-4">
                                    <span className="font-semibold text-slate-700">Total</span>
                                    <span className="text-lg font-bold text-slate-900">{formatPrice(order.grand_total)}</span>
                                </div>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}

function StatusBadge({ status }) {
    const config = {
        pending: { label: "Menunggu Pembayaran", icon: IconClock, cls: "bg-warning-50 text-warning-600" },
        paid: { label: "Lunas", icon: IconCircleCheck, cls: "bg-success-50 text-success-600" },
        failed: { label: "Pembayaran Gagal", icon: IconX, cls: "bg-danger-50 text-danger-600" },
        expired: { label: "Kedaluwarsa", icon: IconX, cls: "bg-slate-100 text-slate-500" },
    }[status] || { label: status, icon: IconClock, cls: "bg-slate-100 text-slate-500" };

    const Icon = config.icon;

    return (
        <span className={`inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold ${config.cls}`}>
            <Icon size={16} />
            {config.label}
        </span>
    );
}
