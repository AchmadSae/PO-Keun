import { useEffect, useMemo, useState } from "react";
import { Head } from "@inertiajs/react";
import toast, { Toaster } from "react-hot-toast";
import {
    IconShoppingCart,
    IconPlus,
    IconMinus,
    IconX,
    IconToolsKitchen2,
    IconMapPin,
    IconAlertTriangle,
    IconCircleCheck,
    IconLoader2,
} from "@tabler/icons-react";

const formatPrice = (value = 0) =>
    Number(value || 0).toLocaleString("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    });

/**
 * Public QR menu (P4-01, no login). The cart lives only in this component's state;
 * the server only ever receives product_id and qty when the order is placed.
 */
export default function PublicMenu({ qrUuid }) {
    const [status, setStatus] = useState("loading"); // loading | error | ready
    const [error, setError] = useState(null);
    const [table, setTable] = useState(null);
    const [menuUrl, setMenuUrl] = useState(null);
    const [checkoutUrl, setCheckoutUrl] = useState(null);
    const [categories, setCategories] = useState([]);
    const [cart, setCart] = useState({});
    const [cartOpen, setCartOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [order, setOrder] = useState(null);

    useEffect(() => {
        let cancelled = false;

        async function load() {
            try {
                const open = await window.axios.get(`/api/qr/${qrUuid}`);
                if (cancelled) return;

                const { table, menu_url, checkout_url } = open.data.data;
                setTable(table);
                setMenuUrl(menu_url);
                setCheckoutUrl(checkout_url);

                const menu = await window.axios.get(menu_url);
                if (cancelled) return;

                setCategories(menu.data.data.categories || []);
                setStatus("ready");
            } catch (e) {
                if (cancelled) return;

                const code = e.response?.status;
                setError(
                    code === 410
                        ? "Sesi meja ini sudah berakhir. Silakan pindai ulang QR di meja."
                        : "Meja tidak ditemukan atau menu belum tersedia.",
                );
                setStatus("error");
            }
        }

        load();

        return () => {
            cancelled = true;
        };
    }, [qrUuid]);

    const products = useMemo(
        () => categories.flatMap((category) => category.products),
        [categories],
    );

    const cartItems = useMemo(
        () =>
            Object.entries(cart)
                .map(([productId, qty]) => {
                    const product = products.find((p) => p.id === Number(productId));

                    return product ? { product, qty } : null;
                })
                .filter(Boolean),
        [cart, products],
    );

    const cartCount = cartItems.reduce((sum, item) => sum + item.qty, 0);
    const cartTotal = cartItems.reduce((sum, item) => sum + item.qty * item.product.price, 0);

    function addToCart(product) {
        if (product.out_of_stock) return;

        setCart((prev) => ({ ...prev, [product.id]: (prev[product.id] || 0) + 1 }));
    }

    function changeQty(productId, delta) {
        setCart((prev) => {
            const next = { ...prev };
            const qty = (next[productId] || 0) + delta;

            if (qty <= 0) {
                delete next[productId];
            } else {
                next[productId] = qty;
            }

            return next;
        });
    }

    async function placeOrder() {
        if (cartItems.length === 0 || submitting) return;

        setSubmitting(true);
        try {
            const response = await window.axios.post(checkoutUrl, {
                items: cartItems.map((item) => ({ product_id: item.product.id, qty: item.qty })),
                payment_method: "cash",
            });

            setOrder(response.data.data);
            setCart({});
            setCartOpen(false);
        } catch (e) {
            const code = e.response?.status;

            if (code === 410) {
                toast.error("Sesi meja ini sudah berakhir. Silakan pindai ulang QR di meja.");
            } else if (code === 422) {
                toast.error(e.response?.data?.message || "Pesanan tidak bisa diproses, periksa kembali keranjang.");
            } else {
                toast.error("Gagal mengirim pesanan. Silakan coba lagi.");
            }
        } finally {
            setSubmitting(false);
        }
    }

    return (
        <>
            <Head title="Menu" />
            <Toaster position="top-center" />

            <div className="min-h-screen bg-slate-50 pb-24">
                {status === "loading" && (
                    <div className="flex min-h-screen items-center justify-center">
                        <IconLoader2 size={32} className="animate-spin text-primary-500" />
                    </div>
                )}

                {status === "error" && (
                    <div className="flex min-h-screen flex-col items-center justify-center gap-3 px-6 text-center">
                        <IconAlertTriangle size={40} className="text-warning-500" />
                        <p className="text-slate-700">{error}</p>
                    </div>
                )}

                {status === "ready" && order && (
                    <div className="flex min-h-screen flex-col items-center justify-center gap-3 px-6 text-center">
                        <IconCircleCheck size={48} className="text-success-500" />
                        <h1 className="text-xl font-bold text-slate-900">Pesanan terkirim</h1>
                        <p className="text-slate-600">
                            Invoice <span className="font-semibold">{order.invoice}</span> · {formatPrice(order.grand_total)}
                        </p>
                        <p className="text-sm text-slate-500">Pesanan Anda sedang diproses dapur. Tunjukkan invoice ini ke kasir bila diminta.</p>
                        <button
                            onClick={() => setOrder(null)}
                            className="mt-4 rounded-xl bg-primary-500 px-6 py-3 text-sm font-semibold text-white hover:bg-primary-600"
                        >
                            Pesan Lagi
                        </button>
                    </div>
                )}

                {status === "ready" && !order && (
                    <>
                        <header className="sticky top-0 z-10 bg-white px-5 py-4 shadow-sm">
                            <div className="flex items-center gap-2 text-slate-900">
                                <IconToolsKitchen2 size={22} className="text-primary-500" />
                                <h1 className="text-lg font-bold">{table?.name || "Menu"}</h1>
                            </div>
                            {table?.location && (
                                <div className="mt-1 flex items-center gap-1 text-xs text-slate-500">
                                    <IconMapPin size={14} />
                                    {table.location}
                                </div>
                            )}
                        </header>

                        <main className="space-y-6 px-5 py-5">
                            {categories.length === 0 && (
                                <p className="py-10 text-center text-sm text-slate-500">Menu belum tersedia untuk meja ini.</p>
                            )}

                            {categories.map((category) => (
                                <section key={category.id ?? "lainnya"}>
                                    <h2 className="mb-3 text-sm font-bold uppercase tracking-wide text-slate-500">{category.name}</h2>
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        {category.products.map((product) => {
                                            const qty = cart[product.id] || 0;

                                            return (
                                                <div
                                                    key={product.id}
                                                    className={`flex gap-3 rounded-2xl border border-slate-200 bg-white p-3 ${
                                                        product.out_of_stock ? "opacity-60" : ""
                                                    }`}
                                                >
                                                    {product.image ? (
                                                        <img
                                                            src={product.image}
                                                            alt={product.title}
                                                            className="h-16 w-16 flex-shrink-0 rounded-xl object-cover"
                                                        />
                                                    ) : (
                                                        <div className="flex h-16 w-16 flex-shrink-0 items-center justify-center rounded-xl bg-slate-100 text-slate-400">
                                                            <IconToolsKitchen2 size={24} />
                                                        </div>
                                                    )}

                                                    <div className="flex min-w-0 flex-1 flex-col">
                                                        <p className="truncate font-semibold text-slate-900">{product.title}</p>
                                                        {product.description && (
                                                            <p className="truncate text-xs text-slate-500">{product.description}</p>
                                                        )}
                                                        <div className="mt-auto flex items-center justify-between pt-2">
                                                            <span className="text-sm font-semibold text-primary-600">
                                                                {formatPrice(product.price)}
                                                            </span>

                                                            {product.out_of_stock ? (
                                                                <span className="rounded-full bg-danger-50 px-2 py-1 text-xs font-medium text-danger-600">
                                                                    Habis
                                                                </span>
                                                            ) : qty > 0 ? (
                                                                <div className="flex items-center gap-2">
                                                                    <button
                                                                        onClick={() => changeQty(product.id, -1)}
                                                                        className="flex h-7 w-7 items-center justify-center rounded-full bg-slate-100 text-slate-600"
                                                                    >
                                                                        <IconMinus size={14} />
                                                                    </button>
                                                                    <span className="w-4 text-center text-sm font-semibold">{qty}</span>
                                                                    <button
                                                                        onClick={() => changeQty(product.id, 1)}
                                                                        className="flex h-7 w-7 items-center justify-center rounded-full bg-primary-500 text-white"
                                                                    >
                                                                        <IconPlus size={14} />
                                                                    </button>
                                                                </div>
                                                            ) : (
                                                                <button
                                                                    onClick={() => addToCart(product)}
                                                                    className="rounded-full bg-primary-500 px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-600"
                                                                >
                                                                    Tambah
                                                                </button>
                                                            )}
                                                        </div>
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </section>
                            ))}
                        </main>

                        {cartCount > 0 && (
                            <button
                                onClick={() => setCartOpen(true)}
                                className="fixed inset-x-5 bottom-5 z-20 flex items-center justify-between rounded-2xl bg-primary-500 px-5 py-4 text-white shadow-xl shadow-primary-500/30"
                            >
                                <span className="flex items-center gap-2 font-semibold">
                                    <IconShoppingCart size={20} />
                                    {cartCount} item
                                </span>
                                <span className="font-bold">{formatPrice(cartTotal)}</span>
                            </button>
                        )}

                        {cartOpen && (
                            <div className="fixed inset-0 z-30 flex flex-col justify-end bg-black/40">
                                <div className="max-h-[80vh] overflow-y-auto rounded-t-3xl bg-white p-5">
                                    <div className="mb-4 flex items-center justify-between">
                                        <h2 className="text-lg font-bold text-slate-900">Keranjang</h2>
                                        <button onClick={() => setCartOpen(false)} className="text-slate-400">
                                            <IconX size={22} />
                                        </button>
                                    </div>

                                    <div className="space-y-3">
                                        {cartItems.map((item) => (
                                            <div key={item.product.id} className="flex items-center justify-between gap-3">
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-medium text-slate-900">{item.product.title}</p>
                                                    <p className="text-xs text-slate-500">{formatPrice(item.product.price)}</p>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <button
                                                        onClick={() => changeQty(item.product.id, -1)}
                                                        className="flex h-7 w-7 items-center justify-center rounded-full bg-slate-100 text-slate-600"
                                                    >
                                                        <IconMinus size={14} />
                                                    </button>
                                                    <span className="w-4 text-center text-sm font-semibold">{item.qty}</span>
                                                    <button
                                                        onClick={() => changeQty(item.product.id, 1)}
                                                        className="flex h-7 w-7 items-center justify-center rounded-full bg-primary-500 text-white"
                                                    >
                                                        <IconPlus size={14} />
                                                    </button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
                                        <span className="font-semibold text-slate-700">Total</span>
                                        <span className="text-lg font-bold text-slate-900">{formatPrice(cartTotal)}</span>
                                    </div>

                                    <button
                                        onClick={placeOrder}
                                        disabled={submitting || cartItems.length === 0}
                                        className="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-primary-500 py-3 font-semibold text-white disabled:opacity-60"
                                    >
                                        {submitting && <IconLoader2 size={18} className="animate-spin" />}
                                        Pesan Sekarang
                                    </button>
                                </div>
                            </div>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
