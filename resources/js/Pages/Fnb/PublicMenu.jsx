import { useEffect, useMemo, useState } from "react";
import { Head } from "@inertiajs/react";
import toast from "react-hot-toast";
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
    IconAdjustmentsHorizontal,
} from "@tabler/icons-react";

const formatPrice = (value = 0) =>
    Number(value || 0).toLocaleString("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0,
    });

/** A cart line is one product with one exact modifier choice; a different choice is a new line. */
function lineKey(productId, modifierIds) {
    return `${productId}:${[...modifierIds].sort((a, b) => a - b).join(",")}`;
}

function modifierMapFor(product) {
    const map = new Map();
    (product.modifier_groups || []).forEach((group) => {
        group.modifiers.forEach((modifier) => map.set(modifier.id, { ...modifier, group_name: group.name }));
    });

    return map;
}

/**
 * Public QR menu (P4-01/P4-02, no login). The cart lives only in this component's state;
 * the server only ever receives product_id, qty and modifier_ids when the order is placed
 * — never a modifier's price, which it looks up itself from the catalog.
 */
export default function PublicMenu({ qrUuid }) {
    const [status, setStatus] = useState("loading"); // loading | error | ready
    const [error, setError] = useState(null);
    const [table, setTable] = useState(null);
    const [menuUrl, setMenuUrl] = useState(null);
    const [checkoutUrl, setCheckoutUrl] = useState(null);
    const [categories, setCategories] = useState([]);
    const [paymentGateways, setPaymentGateways] = useState([]);
    const [selectedGateway, setSelectedGateway] = useState(null);
    const [cart, setCart] = useState({});
    const [cartOpen, setCartOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [order, setOrder] = useState(null);
    const [modifierProduct, setModifierProduct] = useState(null);

    useEffect(() => {
        let cancelled = false;

        async function load() {
            try {
                const open = await window.axios.get(`/api/qr/${qrUuid}`);
                if (cancelled) return;

                const { table, menu_url, checkout_url, payment_gateways } = open.data.data;
                setTable(table);
                setMenuUrl(menu_url);
                setCheckoutUrl(checkout_url);
                setPaymentGateways(payment_gateways || []);
                setSelectedGateway(payment_gateways?.[0]?.value || null);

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
                .map(([key, line]) => {
                    const product = products.find((p) => p.id === line.productId);
                    if (!product) return null;

                    const modifierMap = modifierMapFor(product);
                    const modifiers = line.modifierIds.map((id) => modifierMap.get(id)).filter(Boolean);
                    const unitPrice = product.price + modifiers.reduce((sum, m) => sum + m.price_delta, 0);

                    return { key, product, modifiers, qty: line.qty, unitPrice };
                })
                .filter(Boolean),
        [cart, products],
    );

    const cartCount = cartItems.reduce((sum, item) => sum + item.qty, 0);
    const cartTotal = cartItems.reduce((sum, item) => sum + item.qty * item.unitPrice, 0);

    function addLine(productId, modifierIds, qty = 1) {
        const key = lineKey(productId, modifierIds);
        setCart((prev) => ({
            ...prev,
            [key]: {
                productId,
                modifierIds,
                qty: (prev[key]?.qty || 0) + qty,
            },
        }));
    }

    function addToCart(product) {
        if (product.out_of_stock) return;

        if ((product.modifier_groups || []).length > 0) {
            setModifierProduct(product);
            return;
        }

        addLine(product.id, []);
    }

    function changeQty(key, delta) {
        setCart((prev) => {
            const next = { ...prev };
            const qty = (next[key]?.qty || 0) + delta;

            if (qty <= 0) {
                delete next[key];
            } else {
                next[key] = { ...next[key], qty };
            }

            return next;
        });
    }

    async function placeOrder() {
        if (cartItems.length === 0 || submitting) return;

        setSubmitting(true);
        try {
            const response = await window.axios.post(checkoutUrl, {
                items: cartItems.map((item) => ({
                    product_id: item.product.id,
                    qty: item.qty,
                    modifier_ids: item.modifiers.map((m) => m.id),
                })),
                // P4-03: pay through the tenant's configured gateway when one is available;
                // otherwise the order is recorded as cash (settled at the register, out of scope here).
                payment_method: selectedGateway || "cash",
            });

            const data = response.data.data;
            setCart({});
            setCartOpen(false);

            if (data.payment_url) {
                // Hand off to the gateway's own payment page; it returns to the order-status page.
                window.location.href = data.payment_url;
                return;
            }

            setOrder(data);
        } catch (e) {
            const code = e.response?.status;

            if (code === 410) {
                toast.error("Sesi meja ini sudah berakhir. Silakan pindai ulang QR di meja.", { position: "top-center" });
            } else if (code === 422) {
                toast.error(e.response?.data?.message || "Pesanan tidak bisa diproses, periksa kembali keranjang.", { position: "top-center" });
            } else if (code === 502) {
                toast.error(e.response?.data?.message || "Gagal membuat tautan pembayaran. Silakan coba lagi.", { position: "top-center" });
            } else {
                toast.error("Gagal mengirim pesanan. Silakan coba lagi.", { position: "top-center" });
            }
        } finally {
            setSubmitting(false);
        }
    }

    return (
        <>
            <Head title="Menu" />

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
                        {order.status_url && (
                            <a href={order.status_url} className="text-sm font-semibold text-primary-600 underline">
                                Lihat status pesanan
                            </a>
                        )}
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
                                            const hasModifiers = (product.modifier_groups || []).length > 0;
                                            const qty = !hasModifiers
                                                ? cart[lineKey(product.id, [])]?.qty || 0
                                                : 0;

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
                                                        {hasModifiers && !product.out_of_stock && (
                                                            <p className="mt-0.5 flex items-center gap-1 text-[11px] text-primary-600">
                                                                <IconAdjustmentsHorizontal size={12} />
                                                                Bisa disesuaikan
                                                            </p>
                                                        )}
                                                        <div className="mt-auto flex items-center justify-between pt-2">
                                                            <span className="text-sm font-semibold text-primary-600">
                                                                {formatPrice(product.price)}
                                                            </span>

                                                            {product.out_of_stock ? (
                                                                <span className="rounded-full bg-danger-50 px-2 py-1 text-xs font-medium text-danger-600">
                                                                    Habis
                                                                </span>
                                                            ) : hasModifiers ? (
                                                                <button
                                                                    onClick={() => addToCart(product)}
                                                                    className="rounded-full bg-primary-500 px-3 py-1.5 text-xs font-semibold text-white hover:bg-primary-600"
                                                                >
                                                                    Pilih
                                                                </button>
                                                            ) : qty > 0 ? (
                                                                <div className="flex items-center gap-2">
                                                                    <button
                                                                        onClick={() => changeQty(lineKey(product.id, []), -1)}
                                                                        className="flex h-7 w-7 items-center justify-center rounded-full bg-slate-100 text-slate-600"
                                                                    >
                                                                        <IconMinus size={14} />
                                                                    </button>
                                                                    <span className="w-4 text-center text-sm font-semibold">{qty}</span>
                                                                    <button
                                                                        onClick={() => changeQty(lineKey(product.id, []), 1)}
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
                                            <div key={item.key} className="flex items-center justify-between gap-3">
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-medium text-slate-900">{item.product.title}</p>
                                                    {item.modifiers.length > 0 && (
                                                        <p className="truncate text-xs text-slate-500">
                                                            {item.modifiers.map((m) => m.name).join(", ")}
                                                        </p>
                                                    )}
                                                    <p className="text-xs text-slate-500">{formatPrice(item.unitPrice)}</p>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <button
                                                        onClick={() => changeQty(item.key, -1)}
                                                        className="flex h-7 w-7 items-center justify-center rounded-full bg-slate-100 text-slate-600"
                                                    >
                                                        <IconMinus size={14} />
                                                    </button>
                                                    <span className="w-4 text-center text-sm font-semibold">{item.qty}</span>
                                                    <button
                                                        onClick={() => changeQty(item.key, 1)}
                                                        className="flex h-7 w-7 items-center justify-center rounded-full bg-primary-500 text-white"
                                                    >
                                                        <IconPlus size={14} />
                                                    </button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    {paymentGateways.length > 0 && (
                                        <div className="mt-4 border-t border-slate-100 pt-4">
                                            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                                Metode pembayaran
                                            </p>
                                            <div className="flex flex-wrap gap-2">
                                                {paymentGateways.map((gateway) => (
                                                    <button
                                                        key={gateway.value}
                                                        onClick={() => setSelectedGateway(gateway.value)}
                                                        className={`rounded-full px-3 py-1.5 text-xs font-semibold ${
                                                            selectedGateway === gateway.value
                                                                ? "bg-primary-500 text-white"
                                                                : "bg-slate-100 text-slate-600"
                                                        }`}
                                                    >
                                                        {gateway.label}
                                                    </button>
                                                ))}
                                            </div>
                                        </div>
                                    )}

                                    <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
                                        <span className="font-semibold text-slate-700">Total</span>
                                        <span className="text-lg font-bold text-slate-900">{formatPrice(cartTotal)}</span>
                                    </div>

                                    <button
                                        onClick={placeOrder}
                                        disabled={submitting || cartItems.length === 0 || (paymentGateways.length > 0 && !selectedGateway)}
                                        className="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-primary-500 py-3 font-semibold text-white disabled:opacity-60"
                                    >
                                        {submitting && <IconLoader2 size={18} className="animate-spin" />}
                                        {paymentGateways.length > 0 ? "Lanjut Bayar" : "Pesan Sekarang"}
                                    </button>
                                </div>
                            </div>
                        )}

                        {modifierProduct && (
                            <ModifierPicker
                                product={modifierProduct}
                                onClose={() => setModifierProduct(null)}
                                onConfirm={(modifierIds) => {
                                    addLine(modifierProduct.id, modifierIds);
                                    setModifierProduct(null);
                                }}
                            />
                        )}
                    </>
                )}
            </div>
        </>
    );
}

/** Lets the customer pick from each of a product's modifier groups before it is added to the cart. */
function ModifierPicker({ product, onClose, onConfirm }) {
    const [selections, setSelections] = useState(() =>
        Object.fromEntries((product.modifier_groups || []).map((group) => [group.id, []])),
    );

    const groups = product.modifier_groups || [];

    const toggle = (group, modifierId) => {
        setSelections((prev) => {
            const current = prev[group.id] || [];
            const isSelected = current.includes(modifierId);

            if (group.max_select === 1) {
                return { ...prev, [group.id]: isSelected ? [] : [modifierId] };
            }

            if (isSelected) {
                return { ...prev, [group.id]: current.filter((id) => id !== modifierId) };
            }

            if (current.length >= group.max_select) {
                return prev;
            }

            return { ...prev, [group.id]: [...current, modifierId] };
        });
    };

    const isValid = groups.every((group) => {
        const count = (selections[group.id] || []).length;
        const min = group.is_required ? Math.max(1, group.min_select) : group.min_select;

        return count >= min && count <= group.max_select;
    });

    const extraTotal = Object.values(selections)
        .flat()
        .reduce((sum, modifierId) => {
            const modifier = groups.flatMap((g) => g.modifiers).find((m) => m.id === modifierId);

            return sum + (modifier?.price_delta || 0);
        }, 0);

    return (
        <div className="fixed inset-0 z-40 flex flex-col justify-end bg-black/40">
            <div className="max-h-[85vh] overflow-y-auto rounded-t-3xl bg-white p-5">
                <div className="mb-4 flex items-center justify-between">
                    <h2 className="text-lg font-bold text-slate-900">{product.title}</h2>
                    <button onClick={onClose} className="text-slate-400">
                        <IconX size={22} />
                    </button>
                </div>

                <div className="space-y-5">
                    {groups.map((group) => (
                        <div key={group.id}>
                            <div className="mb-2 flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-slate-800">{group.name}</h3>
                                <span className="text-xs text-slate-400">
                                    {group.is_required ? "Wajib dipilih" : "Opsional"}
                                    {group.max_select > 1 ? ` · maks ${group.max_select}` : ""}
                                </span>
                            </div>
                            <div className="space-y-2">
                                {group.modifiers.map((modifier) => {
                                    const checked = (selections[group.id] || []).includes(modifier.id);

                                    return (
                                        <label
                                            key={modifier.id}
                                            className={`flex items-center justify-between rounded-xl border px-4 py-3 text-sm ${
                                                checked ? "border-primary-400 bg-primary-50" : "border-slate-200 bg-white"
                                            }`}
                                        >
                                            <span className="flex items-center gap-2">
                                                <input
                                                    type={group.max_select === 1 ? "radio" : "checkbox"}
                                                    name={`group-${group.id}`}
                                                    checked={checked}
                                                    onChange={() => toggle(group, modifier.id)}
                                                />
                                                {modifier.name}
                                            </span>
                                            {modifier.price_delta !== 0 && (
                                                <span className="text-xs text-slate-500">
                                                    {modifier.price_delta > 0 ? "+" : ""}
                                                    {formatPrice(modifier.price_delta)}
                                                </span>
                                            )}
                                        </label>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </div>

                <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
                    <span className="font-semibold text-slate-700">Harga</span>
                    <span className="text-lg font-bold text-slate-900">{formatPrice(product.price + extraTotal)}</span>
                </div>

                <button
                    onClick={() => onConfirm(Object.values(selections).flat())}
                    disabled={!isValid}
                    className="mt-4 flex w-full items-center justify-center gap-2 rounded-xl bg-primary-500 py-3 font-semibold text-white disabled:opacity-40"
                >
                    Tambah ke Keranjang
                </button>
            </div>
        </div>
    );
}
