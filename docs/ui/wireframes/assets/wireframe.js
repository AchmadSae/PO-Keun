/* Wireframe PO-Keun (P7-01). Tiga tugas: kerangka aplikasi, ikon, dan alat halaman.
   Isi tiap layar ada di HTML; menu cukup diubah di NAV. */
(function () {
  // Menu yang sudah disaring profil dan capability (PRD 18.1). Nama grup = tingkat pertama.
  const PENJUALAN = ["Riwayat", "Retur", "Piutang", "Shift kasir"];
  const PEMBELIAN = ["Supplier", "Purchase order", "Penerimaan", "Retur supplier", "Hutang"];
  const PELANGGAN = ["Pelanggan", "Member", "Voucher", "Segmen", "Kampanye"];
  const PENGATURAN = ["Profil toko", "Outlet", "Pembayaran", "Pajak dan layanan", "Printer", "Pengguna dan peran", "Loyalty dan target", "Impor data", "Langganan", "Audit"];
  const NAV = {
    fnb: ["Kopi Senja", [["Beranda"], ["Kasir"], ["Pesanan", ["Dapur", "Meja dan QR", "Reservasi"]], ["Penjualan", PENJUALAN],
      ["Produk", ["Produk", "Kategori", "Modifier", "Promo", "Daftar harga"]], ["Stok", ["Mutasi", "Opname", "Transfer", "Batch"]],
      ["Pembelian", PEMBELIAN], ["Pelanggan", PELANGGAN], ["Laporan"], ["Pengaturan", PENGATURAN]], "Outlet Kemang", "Rani, pemilik", "07.58"],
    retail: ["Toko Rupa", [["Beranda"], ["Kasir"], ["Penjualan", PENJUALAN],
      ["Produk", ["Produk", "Kategori", "Promo", "Daftar harga"]], ["Stok", ["Mutasi", "Opname", "Transfer", "Batch"]],
      ["Toko online", ["Pesanan online", "Produk online", "Ongkir", "Profil toko online"]],
      ["Pembelian", PEMBELIAN], ["Pelanggan", PELANGGAN], ["Laporan"], ["Pengaturan", PENGATURAN]], "Outlet Pusat", "Sari, pemilik", "09.02"],
    platform: ["PO-Keun Platform", [["Tenant"], ["Langganan"], ["Invoice"], ["Paket"], ["Kesehatan"], ["Audit"]], null],
  };

  const ICONS = {
    search: '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
    scan: '<path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M8 8v8M12 8v8M16 8v8"/>',
    plus: '<path d="M12 5v14M5 12h14"/>', minus: '<path d="M5 12h14"/>', x: '<path d="m6 6 12 12M18 6 6 18"/>',
    check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>', down: '<path d="m6 9 6 6 6-6"/>', left: '<path d="m15 6-6 6 6 6"/>', right: '<path d="m9 6 6 6-6 6"/>',
    alert: '<path d="M12 4 2.8 19.5h18.4zM12 10v4M12 17v.1"/>', info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.1"/>',
    offline: '<path d="M3 3l18 18M8.5 15.5a5 5 0 0 1 7 0M5 12a10 10 0 0 1 4-2.4M19 12a10 10 0 0 0-5-2.6M12 19v.1"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>', print: '<path d="M7 9V4h10v5M7 17H4v-7h16v7h-3M7 14h10v6H7z"/>',
    lock: '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
  };
  document.querySelectorAll("[data-i]").forEach((el) => {
    el.outerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true">' + ICONS[el.dataset.i] + "</svg>";
  });

  // <div class="frame" data-shell="fnb" data-active="Stok/Transfer"> isi </div>
  // data-shift="off" untuk toko yang belum berjualan: label shift tidak tampil.
  document.querySelectorAll("[data-shell]").forEach((frame) => {
    const [brand, items, outlet, owner, shift] = NAV[frame.dataset.shell];
    const [group, child] = (frame.dataset.active || "").split("/");
    const menu = items.map(([name, subs]) => {
      const open = name === group && subs;
      const list = open ? "<ul>" + subs.map((s) => `<li class="${s === child ? "on" : ""}"><span>${s}</span></li>`).join("") + "</ul>" : "";
      return `<li class="${open ? "open" : name === group ? "on" : ""}"><span>${name}</span>${list}</li>`;
    }).join("");
    const down = '<svg viewBox="0 0 24 24" aria-hidden="true">' + ICONS.down + "</svg>";
    const bar = outlet
      ? `<span class="btn ghost sm">${frame.dataset.outlet || outlet} ${down}</span>${frame.dataset.shift === "off" ? "" : `<span class="tag ok">Shift buka ${shift}</span>`}<span class="sp"></span><span>${frame.dataset.user || owner}</span>`
      : '<span class="tag">Data central saja</span><span class="sp"></span><span>operator@po-keun</span>';
    const main = document.createElement("div");
    main.innerHTML = `<div class="bar">${bar}</div>`;
    const body = document.createElement("div");
    body.className = "body stack";
    body.append(...frame.childNodes);
    main.append(body);
    const shell = document.createElement("div");
    shell.className = "shell";
    shell.innerHTML = `<div class="side"><b>${brand}</b><ul>${menu}</ul></div>`;
    shell.append(main);
    frame.append(shell);
  });

  // Daftar layar di kiri dibangun dari judul, supaya tidak pernah berbeda dengan isinya.
  const nav = document.querySelector(".doc-nav");
  if (nav) {
    document.querySelectorAll(".group, .scr").forEach((el) => {
      if (el.matches(".group")) {
        nav.insertAdjacentHTML("beforeend", `<h2>${el.textContent}</h2>`);
        return;
      }
      const title = el.querySelector("h3");
      const id = title.querySelector("span").textContent;
      nav.insertAdjacentHTML("beforeend", `<a href="#${el.id}"><span>${id}</span>${title.textContent.replace(id, "").trim()}</a>`);
    });
  }

  const root = document.documentElement;
  const store = { get: (k) => { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* file:// */ } } };
  root.dataset.theme = store.get("wf-theme") || "light";
  root.dataset.notes = store.get("wf-notes") || "on";
  const toggle = (id, key, a, b, label) => {
    const button = document.getElementById(id);
    if (!button) return;
    const paint = () => { button.textContent = label[root.dataset[key]]; };
    button.addEventListener("click", () => { root.dataset[key] = root.dataset[key] === a ? b : a; store.set("wf-" + key, root.dataset[key]); paint(); });
    paint();
  };
  toggle("t-theme", "theme", "light", "dark", { light: "Tema gelap", dark: "Tema terang" });
  toggle("t-notes", "notes", "on", "off", { on: "Sembunyikan catatan", off: "Tampilkan catatan" });
  if (location.hash) document.querySelector(location.hash)?.scrollIntoView();
})();
