<x-filament-panels::page>
    <style>
        .po-wrap { font-size: 14px; }
        .po-tabs, .po-row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 16px; }
        .po-btn {
            min-height: 38px; border: 1px solid #d1d5db; border-radius: 8px;
            background: #fff; color: #374151; padding: 0 14px; font-weight: 600; cursor: pointer;
            display: inline-flex; align-items: center; justify-content: center; text-decoration: none;
            transition: all 0.15s ease;
        }
        .po-btn:hover { background: #f9fafb; border-color: #9ca3af; }
        .dark .po-btn { background: #18181b; border-color: #3f3f46; color: #e4e4e7; }
        .dark .po-btn:hover { background: #27272a; }
        .po-btn.on { background: #d97706; border-color: #d97706; color: #fff; }
        .po-btn.on:hover { background: #b45309; border-color: #b45309; }
        .po-btn.soft { background: #fef3c7; border-color: #fde68a; color: #92400e; }
        .dark .po-btn.soft { background: rgba(217, 119, 6, 0.15); border-color: rgba(217, 119, 6, 0.3); color: #fbbf24; }
        .po-btn.danger { color: #dc2626; border-color: #fecaca; background: #fef2f2; }
        .dark .po-btn.danger { color: #f87171; border-color: rgba(239, 68, 68, 0.3); background: rgba(239, 68, 68, 0.1); }
        .po-box {
            background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
            padding: 18px; margin-bottom: 16px; overflow-x: auto;
            box-shadow: 0 1px 2px rgba(0,0,0,0.04);
        }
        .dark .po-box { background: #18181b; border-color: #27272a; }
        .po-tbl { width: 100%; border-collapse: collapse; }
        .po-tbl th, .po-tbl td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #f3f4f6; }
        .dark .po-tbl th, .dark .po-tbl td { border-color: #27272a; }
        .po-tbl th { color: #6b7280; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.03em; }
        .dark .po-tbl th { color: #a1a1aa; }
        .po-num { text-align: right; white-space: nowrap; }
        .po-inp {
            min-height: 38px; border: 1px solid #d1d5db; border-radius: 8px;
            background: #fff; color: #111827; padding: 0 10px; width: 100%;
        }
        .po-inp:focus { outline: none; border-color: #d97706; box-shadow: 0 0 0 2px rgba(217, 119, 6, 0.15); }
        .dark .po-inp { background: #09090b; border-color: #3f3f46; color: #f4f4f5; }
        .po-lbl { display: flex; flex-direction: column; gap: 5px; font-weight: 600; font-size: 12px; color: #4b5563; flex: 1 1 200px; }
        .dark .po-lbl { color: #a1a1aa; }
    </style>

    <div
        class="po-wrap"
        wire:ignore
        wire:init="loadSuppliers"
        x-data="{
            tab: (['WJY','WHN','WPINDUS','P.EDY','SUP','TTD'].includes(new URLSearchParams(window.location.search).get('tab')) ? new URLSearchParams(window.location.search).get('tab') : 'WPINDUS'),
            view: 'list',
            q: '',
            saving: false,
            err: '',
            pos: @js($pos),
            suppliers: @entangle('suppliers'),
            cur: null,
            form: {
                tanggal: '{{ now()->toDateString() }}',
                akuntansi_supplier_id: '',
                nama_supplier: '',
                alamat: '',
                termin_pembayaran: '',
                keterangan: '',
                ppn: true,
                items: [{ nama_barang: '', qty: 1, satuan: 'Pcs', harga: 0, ket_item: '' }]
            },
            supForm: { id: null, nama: '', telepon: '', alamat: '' },
            supQ: '',
            supModal: false,
            statusModal: false,
            statusTarget: null,
            statusForm: { status: 'acc', keterangan: '' },
            buktiModalUrl: null,
            tabs: [
                { k: 'WJY', l: 'PO Wijaya' },
                { k: 'WHN', l: 'PO Wahana' },
                { k: 'WPINDUS', l: 'PO WPIndus' },
                { k: 'P.EDY', l: 'PO P. Edy' },
                { k: 'SUP', l: 'Master Supplier' },
                { k: 'TTD', l: 'Tanda Tangan' }
            ],
            rp(n) { return 'Rp' + Math.round(Number(n) || 0).toLocaleString('id-ID'); },
            tgl(t) { return t ? t.split('-').reverse().join('/') : '-'; },
            go(k) {
                this.tab = k;
                this.view = 'list';
                this.q = '';
                this.err = '';
                const url = new URL(window.location.href);
                url.searchParams.set('tab', k);
                window.history.replaceState(null, '', url);
            },
            filteredPos() {
                const s = this.q.toLowerCase();
                return this.pos.filter(p => {
                    if (p.kode_unit !== this.tab) return false;
                    if (!s) return true;
                    const text = (p.no_po + ' ' + p.nama_supplier + ' ' + p.items.map(i => i.nama_barang + ' ' + (i.ket_item || '')).join(' ')).toLowerCase();
                    return text.includes(s);
                });
            },
            grandTotal(p) {
                const sub = Number(p.total) || 0;
                return p.ppn ? sub * 1.11 : sub;
            },
            startCreate() {
                const firstSup = this.suppliers[0] || null;
                this.form = {
                    id: null,
                    no_po: '',
                    tanggal: '{{ now()->toDateString() }}',
                    akuntansi_supplier_id: firstSup ? String(firstSup.id) : '',
                    nama_supplier: firstSup ? firstSup.nama : '',
                    alamat: '',
                    termin_pembayaran: '',
                    keterangan: '',
                    ppn: this.tab !== 'WJY',
                    items: [{ nama_barang: '', qty: 1, satuan: 'Pcs', harga: 0, ket_item: '' }]
                };
                this.err = '';
                this.view = 'form';
            },
            startEdit(p) {
                this.form = {
                    id: p.id,
                    no_po: p.no_po,
                    tanggal: p.tanggal,
                    akuntansi_supplier_id: p.akuntansi_supplier_id ? String(p.akuntansi_supplier_id) : '',
                    nama_supplier: p.nama_supplier === '-' ? '' : p.nama_supplier,
                    alamat: p.alamat || '',
                    termin_pembayaran: p.termin_pembayaran === '-' ? '' : p.termin_pembayaran,
                    keterangan: p.keterangan || '',
                    ppn: Boolean(p.ppn),
                    items: p.items.map(i => ({
                        nama_barang: i.nama_barang,
                        qty: i.qty,
                        satuan: i.satuan,
                        harga: i.harga,
                        ket_item: i.ket_item || ''
                    }))
                };
                this.err = '';
                this.view = 'form';
            },
            syncSupplierFromName() {
                const sup = this.suppliers.find(s => s.nama.toLowerCase() === (this.form.nama_supplier || '').trim().toLowerCase());
                this.form.akuntansi_supplier_id = sup ? String(sup.id) : '';
            },
            supplierAlamat(id, nama) {
                const sup = this.suppliers.find(s =>
                    (id && String(s.id) === String(id)) ||
                    (nama && s.nama.toLowerCase() === String(nama).trim().toLowerCase())
                );
                return sup?.alamat || '';
            },
            formSub() {
                return this.form.items.reduce((a, x) => a + (Number(x.qty) || 0) * (Number(x.harga) || 0), 0);
            },
            async submitPo() {
                if (this.form.items.some(x => !x.nama_barang.trim() || !(Number(x.qty) > 0))) {
                    this.err = 'Isi nama barang dan qty lebih dari 0 di setiap baris.';
                    return;
                }
                this.err = '';
                this.saving = true;
                this.syncSupplierFromName();
                const saved = await $wire.simpanPo({
                    id: this.form.id || null,
                    kode_unit: this.tab,
                    tanggal: this.form.tanggal,
                    akuntansi_supplier_id: this.form.akuntansi_supplier_id,
                    nama_supplier: this.form.nama_supplier,
                    alamat: this.form.alamat,
                    termin_pembayaran: this.form.termin_pembayaran,
                    keterangan: this.form.keterangan,
                    ppn: this.form.ppn,
                    items: this.form.items
                });
                this.pos = $wire.pos;
                this.saving = false;
                if (saved) {
                    this.cur = saved;
                    this.view = 'print';
                }
            },
            async submitSupplier() {
                if (!this.supForm.nama.trim()) return;
                this.saving = true;
                if (this.supForm.id) {
                    this.suppliers = await $wire.updateSupplier(this.supForm.id, this.supForm);
                } else {
                    this.suppliers = await $wire.tambahSupplier(this.supForm);
                }
                this.supForm = { id: null, nama: '', telepon: '', alamat: '' };
                this.supModal = false;
                this.saving = false;
            },
            openAddSupplier() {
                this.supForm = { id: null, nama: '', telepon: '', alamat: '' };
                this.supModal = true;
            },
            editSupplier(sup) {
                this.supForm = {
                    id: sup.id,
                    nama: sup.nama || '',
                    telepon: sup.telepon || '',
                    alamat: sup.alamat || ''
                };
                this.supModal = true;
            },
            editCurrentSupplier() {
                const id = this.form.akuntansi_supplier_id;
                const nama = (this.form.nama_supplier || '').trim().toLowerCase();
                const sup = this.suppliers.find(s => (id && Number(s.id) === Number(id)) || (nama && (s.nama || '').trim().toLowerCase() === nama));
                if (sup) {
                    this.editSupplier(sup);
                } else if (this.form.nama_supplier) {
                    this.supForm = { id: null, nama: this.form.nama_supplier, telepon: '', alamat: '' };
                    this.supModal = true;
                }
            },
            filteredSuppliers() {
                const s = this.supQ.toLowerCase();
                if (!s) return this.suppliers;
                return this.suppliers.filter(sup =>
                    ((sup.nama || '') + ' ' + (sup.telepon || '') + ' ' + (sup.alamat || '')).toLowerCase().includes(s)
                );
            },
            async removePo(id) {
                if (!confirm('Hapus PO ini?')) return;
                await $wire.hapusPo(id);
                this.pos = $wire.pos;
            },
            openStatusModal(p) {
                this.statusTarget = p;
                this.statusForm = {
                    status: p.status || 'acc',
                    keterangan: p.status_keterangan || ''
                };
                this.statusModal = true;
            },
            async submitStatus() {
                if (!this.statusTarget || this.statusTarget.status) return;
                this.saving = true;
                await $wire.simpanStatus(this.statusTarget.id, this.statusForm.status, this.statusForm.keterangan);
                this.pos = $wire.pos;
                this.saving = false;
                this.statusModal = false;
                this.statusTarget = null;
            }
        }"
    >
        <nav class="po-tabs">
            <template x-for="t in tabs" :key="t.k">
                <button type="button" @click="go(t.k)" :class="tab === t.k ? 'po-btn on' : 'po-btn'" x-text="t.l"></button>
            </template>
        </nav>

        @if(!$hasTtd)
            <div class="po-box" style="border-color:#f59e0b;background:rgba(245,158,11,0.1);" x-show="tab !== 'TTD'">
                <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;">
                    <div>
                        <div style="font-weight:700;">Anda belum memiliki tanda tangan</div>
                        <div style="font-size:13px;">Silakan buat atau upload tanda tangan agar otomatis muncul di Nota PO.</div>
                    </div>
                    <button type="button" @click="go('TTD')" class="po-btn on">Buat Tanda Tangan</button>
                </div>
            </div>
        @endif

        <!-- MANAJEMEN TANDA TANGAN -->
        <div x-show="tab === 'TTD'" x-cloak>
            <div class="po-box"
                x-data="{
                    mode: 'draw',
                    drawing: false,
                    hasStroke: false,
                    hasTtd: @js($hasTtd),
                    confirmReplace: false,
                    pendingType: null,
                    ctx: null,
                    initPad() {
                        const c = this.$refs.pad;
                        if (!c) return;
                        const dpr = Math.max(window.devicePixelRatio || 1, 2);
                        c.width = 360 * dpr;
                        c.height = 140 * dpr;
                        this.ctx = c.getContext('2d');
                        this.ctx.scale(dpr, dpr);
                        this.ctx.lineWidth = 2.5;
                        this.ctx.lineCap = 'round';
                        this.ctx.lineJoin = 'round';
                        this.ctx.strokeStyle = '#000';
                    },
                    pos(e) {
                        const r = this.$refs.pad.getBoundingClientRect();
                        const t = e.touches ? e.touches[0] : e;
                        return { x: t.clientX - r.left, y: t.clientY - r.top };
                    },
                    start(e) {
                        this.drawing = true;
                        this.hasStroke = true;
                        const p = this.pos(e);
                        this.ctx.beginPath();
                        this.ctx.moveTo(p.x, p.y);
                    },
                    move(e) {
                        if (!this.drawing) return;
                        const p = this.pos(e);
                        this.ctx.lineTo(p.x, p.y);
                        this.ctx.stroke();
                    },
                    stop() { this.drawing = false; },
                    clearPad() {
                        this.ctx.clearRect(0, 0, this.$refs.pad.width, this.$refs.pad.height);
                        this.hasStroke = false;
                    },
                    savePad() {
                        if (!this.hasStroke) return;
                        if (this.hasTtd) {
                            this.pendingType = 'draw';
                            this.confirmReplace = true;
                            return;
                        }
                        $wire.simpanTtdCanvas(this.$refs.pad.toDataURL('image/png'));
                    },
                    saveUpload() {
                        if (this.hasTtd) {
                            this.pendingType = 'upload';
                            this.confirmReplace = true;
                            return;
                        }
                        $wire.simpanTtd();
                    },
                    confirmSave() {
                        this.confirmReplace = false;
                        if (this.pendingType === 'draw') {
                            $wire.simpanTtdCanvas(this.$refs.pad.toDataURL('image/png'));
                        } else if (this.pendingType === 'upload') {
                            $wire.simpanTtd();
                        }
                        this.pendingType = null;
                    }
                }"
                x-init="initPad()"
            >
                <div style="font-weight:700;font-size:15px;margin-bottom:10px;">Manajemen Tanda Tangan Saya</div>

                @if($hasTtd && auth()->user()?->tanda_tangan)
                    @php
                        $ttdFilePath = storage_path('app/public/' . auth()->user()->tanda_tangan);
                    @endphp
                    <div style="margin-bottom:16px;padding:12px;border:1px solid #e5e7eb;border-radius:8px;display:inline-block;background:#fff;">
                        @if(file_exists($ttdFilePath))
                            <img src="data:image/{{ pathinfo($ttdFilePath, PATHINFO_EXTENSION) }};base64,{{ base64_encode(file_get_contents($ttdFilePath)) }}" alt="TTD Saya" style="max-height:80px;display:block;">
                        @endif
                    </div>
                    <div style="margin-bottom:16px;">
                        <button type="button" wire:click="hapusTtd" wire:confirm="Hapus tanda tangan?" class="po-btn danger">Hapus Tanda Tangan</button>
                    </div>
                @endif

                <div style="display:flex;gap:8px;margin-bottom:10px;">
                    <button type="button" @click="mode = 'draw'" :class="mode === 'draw' ? 'po-btn on' : 'po-btn'">Gambar Langsung</button>
                    <button type="button" @click="mode = 'upload'" :class="mode === 'upload' ? 'po-btn on' : 'po-btn'">Upload Gambar</button>
                </div>

                <div x-show="mode === 'draw'">
                    <canvas
                        x-ref="pad"
                        width="360"
                        height="140"
                        style="width:360px;height:140px;background:#fff;border:1px solid #d1d5db;border-radius:8px;touch-action:none;cursor:crosshair;display:block;max-width:100%;"
                        @mousedown="start($event)"
                        @mousemove="move($event)"
                        @mouseup="stop()"
                        @mouseleave="stop()"
                        @touchstart.prevent="start($event)"
                        @touchmove.prevent="move($event)"
                        @touchend="stop()"
                    ></canvas>
                    <div style="display:flex;gap:8px;margin-top:8px;">
                        <button type="button" @click="clearPad()" class="po-btn">Bersihkan</button>
                        <button type="button" @click="savePad()" class="po-btn on">Simpan Tanda Tangan</button>
                    </div>
                </div>

                <form x-show="mode === 'upload'" @submit.prevent="saveUpload()" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
                    <input type="file" wire:model="ttdFile" accept="image/*" class="po-inp" style="max-width:280px;padding:6px;">
                    <button type="submit" class="po-btn on">Simpan Tanda Tangan</button>
                    @error('ttdFile') <span style="color:#dc2626;font-size:12px;">{{ $message }}</span> @enderror
                </form>

                <!-- MODAL KONFIRMASI REPLACE TANDA TANGAN -->
                <div x-show="confirmReplace" x-cloak style="position:fixed;inset:0;z-index:50;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,0.5);padding:16px;">
                    <div class="po-box" style="max-width:420px;width:100%;margin:0;">
                        <div style="font-weight:700;font-size:16px;margin-bottom:8px;">Ganti Tanda Tangan?</div>
                        <p style="margin:0 0 16px;font-size:13px;opacity:0.85;">
                            Anda sudah memiliki tanda tangan yang tersimpan. Apakah Anda yakin ingin menggantinya dengan tanda tangan baru?
                        </p>
                        <div style="display:flex;justify-content:flex-end;gap:8px;">
                            <button type="button" @click="confirmReplace = false; pendingType = null" class="po-btn">Batal</button>
                            <button type="button" @click="confirmSave()" class="po-btn on">Ya, Ganti Tanda Tangan</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MASTER SUPPLIER -->
        <div x-show="tab === 'SUP'" x-cloak>
            <div class="po-row">
                <input type="text" x-model="supQ" placeholder="Cari nama, telepon, atau alamat supplier..." class="po-inp" style="flex:1 1 260px">
                <button type="button" @click="openAddSupplier()" class="po-btn on">+ Tambah Supplier</button>
            </div>
            <div class="po-box">
                <table class="po-tbl">
                    <thead>
                        <tr><th>Nama supplier</th><th>No. Telepon</th><th>Alamat</th><th></th></tr>
                    </thead>
                    <tbody>
                        <template x-for="sup in filteredSuppliers()" :key="sup.id">
                            <tr>
                                <td x-text="sup.nama"></td>
                                <td x-text="sup.telepon || '-'"></td>
                                <td x-text="sup.alamat || '-'"></td>
                                <td style="text-align:right">
                                    <button type="button" @click="editSupplier(sup)" class="po-btn">Edit</button>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="filteredSuppliers().length === 0">
                            <td colspan="4">Tidak ada data supplier.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

            <!-- MODAL TAMBAH / EDIT SUPPLIER -->
            <div x-show="supModal" x-cloak style="position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.55);backdrop-filter:blur(4px);">
                <div @click.self="supModal = false" style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;padding:16px;">
                    <div class="po-box" style="width:100%;max-width:460px;margin:0;">
                    <div style="font-weight:700;font-size:15px;margin-bottom:10px;" x-text="supForm.id ? 'Edit Supplier' : 'Tambah Supplier Baru'"></div>
                    <div style="display:flex;flex-direction:column;gap:8px;">
                        <label class="po-lbl" style="flex:none;">
                            Nama Supplier
                            <input type="text" x-model="supForm.nama" placeholder="Nama supplier..." class="po-inp">
                        </label>
                        <label class="po-lbl" style="flex:none;">
                            No. Telepon
                            <input type="text" x-model="supForm.telepon" placeholder="08xx / (021)..." class="po-inp">
                        </label>
                        <label class="po-lbl" style="flex:none;">
                            Alamat Supplier
                            <textarea rows="3" x-model="supForm.alamat" placeholder="Alamat lengkap supplier..." class="po-inp" style="padding:8px 10px;resize:vertical;"></textarea>
                        </label>
                    </div>
                    <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px;">
                        <button type="button" @click="supModal = false" class="po-btn">Batal</button>
                        <button type="button" @click="submitSupplier()" :disabled="saving" class="po-btn on" x-text="saving ? 'Menyimpan...' : (supForm.id ? 'Simpan Perubahan' : 'Tambah Supplier')"></button>
                    </div>
                    </div>
                </div>
            </div>

        <!-- LIST PO -->
        <div x-show="tab !== 'SUP' && tab !== 'TTD' && view === 'list'" x-cloak>
            <div class="po-row">
                <input type="text" x-model="q" placeholder="Cari no. PO, supplier, barang..." class="po-inp" style="flex:1 1 260px">
                <button type="button" @click="startCreate()" class="po-btn on">+ Buat PO</button>
            </div>
            <div class="po-box">
                <table class="po-tbl">
                    <thead>
                        <tr>
                            <th>No. PO</th>
                            <th>Tanggal</th>
                            <th>Supplier</th>
                            <th>Item</th>
                            <th>Barang</th>
                            <th>Diajukan Oleh</th>
                            <th>Status</th>
                            <th class="po-num">Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="p in filteredPos()" :key="p.id">
                            <tr>
                                <td style="font-weight:600" x-text="p.no_po"></td>
                                <td x-text="tgl(p.tanggal)"></td>
                                <td x-text="p.nama_supplier"></td>
                                <td x-text="p.items.length"></td>
                                <td x-text="p.items.map(i => i.nama_barang).filter(Boolean).join(', ') || '-'"></td>
                                <td x-text="p.creator || '-'"></td>
                                <td>
                                    <span x-show="p.status === 'acc'" style="background:#dcfce7;color:#166534;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:700;">ACC</span>
                                    <span x-show="p.status === 'tolak'" style="background:#fee2e2;color:#991b1b;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:700;">TOLAK</span>
                                    <span x-show="!p.status" style="background:#f3f4f6;color:#4b5563;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:600;">Pending</span>
                                </td>
                                <td class="po-num" style="font-weight:600" x-text="rp(grandTotal(p))"></td>
                                <td>
                                    <span style="display:flex;gap:6px;justify-content:flex-end">
                                        <button type="button" @click="cur = p; view = 'print'" class="po-btn">Lihat</button>
                                        <button type="button" x-show="!p.status" @click="openStatusModal(p)" class="po-btn">Validasi</button>
                                        <button type="button" x-show="!p.status" @click="startEdit(p)" class="po-btn">Edit</button>
                                        <a :href="p.nota_url" target="_blank" class="po-btn soft">Cetak</a>
                                        <button type="button" x-show="!p.status" @click="removePo(p.id)" class="po-btn danger">Hapus</button>
                                    </span>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="filteredPos().length === 0">
                            <td colspan="9" style="text-align:center;color:#6b7280;padding:24px;">Belum ada PO yang cocok.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- FORM BUAT PO -->
        <div x-show="tab !== 'SUP' && tab !== 'TTD' && view === 'form'" x-cloak>
            <div class="po-box">
                <div style="font-weight:700;font-size:15px;margin-bottom:12px;" x-text="form.id ? 'Edit PO — ' + form.no_po : 'Buat PO Baru — ' + tab"></div>
                <div class="po-row" style="margin:0">
                    <label class="po-lbl">
                        Tanggal
                        <input type="date" x-model="form.tanggal" class="po-inp">
                    </label>
                    <label class="po-lbl">
                        Supplier (ketik untuk cari)
                        <input type="text" list="supplier-list" x-model="form.nama_supplier" @input="syncSupplierFromName()" @change="syncSupplierFromName()" placeholder="Pilih atau ketik nama supplier..." class="po-inp">
                        <datalist id="supplier-list">
                            <template x-for="sup in suppliers" :key="sup.id">
                                <option :value="sup.nama"></option>
                            </template>
                        </datalist>
                    </label>
                    <label class="po-lbl">
                        Alamat Supplier
                        <div style="display:flex;gap:6px;align-items:center;">
                            <input type="text" :value="supplierAlamat(form.akuntansi_supplier_id, form.nama_supplier) || '-'" readonly @click="editCurrentSupplier()" title="Klik untuk edit supplier" class="po-inp" style="opacity:0.9;cursor:pointer;flex:1;">
                            <button type="button" @click="editCurrentSupplier()" :disabled="!form.akuntansi_supplier_id && !form.nama_supplier" class="po-btn" style="white-space:nowrap;">Edit Supplier</button>
                        </div>
                    </label>
                    <label class="po-lbl">
                        Termin Pembayaran
                        <input type="text" x-model="form.termin_pembayaran" placeholder="30 hari / Cash" class="po-inp">
                    </label>
                    <label class="po-lbl">
                        Alamat Pengiriman (opsional)
                        <input type="text" x-model="form.alamat" placeholder="Alamat pengiriman..." class="po-inp">
                    </label>
                    <label class="po-lbl" style="flex:0 0 110px" x-show="tab !== 'WJY'">
                        PPN 11%
                        <input type="checkbox" x-model="form.ppn" style="width:22px;height:22px;accent-color:#d97706;">
                    </label>
                </div>
            </div>

            <div class="po-box">
                <table class="po-tbl">
                    <thead>
                        <tr>
                            <th>Nama barang</th>
                            <th style="width:90px">Qty</th>
                            <th style="width:100px">Satuan</th>
                            <th style="width:140px">Harga</th>
                            <th>Keterangan</th>
                            <th class="po-num">Jumlah</th>
                            <th style="width:80px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="(item, idx) in form.items" :key="idx">
                            <tr>
                                <td><input type="text" x-model="item.nama_barang" placeholder="Nama barang..." class="po-inp"></td>
                                <td><input type="number" step="0.01" min="0" x-model.number="item.qty" class="po-inp"></td>
                                <td><input type="text" x-model="item.satuan" class="po-inp"></td>
                                <td><input type="number" step="0.01" min="0" x-model.number="item.harga" class="po-inp"></td>
                                <td><input type="text" x-model="item.ket_item" placeholder="Opsional..." class="po-inp"></td>
                                <td class="po-num" style="font-weight:600" x-text="rp((item.qty || 0) * (item.harga || 0))"></td>
                                <td>
                                    <button type="button" @click="if(form.items.length > 1) form.items.splice(idx, 1)" class="po-btn danger">Hapus</button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>

                <div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px">
                    <button type="button" @click="form.items.push({ nama_barang: '', qty: 1, satuan: 'Pcs', harga: 0, ket_item: '' })" class="po-btn">+ Tambah item</button>
                    <div class="po-num" style="line-height:1.6">
                        <div>Subtotal <span x-text="rp(formSub())"></span></div>
                        <div x-show="form.ppn">PPN 11% <span x-text="rp(formSub() * 0.11)"></span></div>
                        <div style="font-size:15px;font-weight:700;">Total <span x-text="rp(form.ppn ? formSub() * 1.11 : formSub())"></span></div>
                    </div>
                </div>
            </div>

            <div class="po-row">
                <button type="button" @click="view = 'list'" class="po-btn">Batal</button>
                <button type="button" @click="submitPo()" :disabled="saving" class="po-btn on" x-text="saving ? 'Menyimpan...' : 'Simpan PO'"></button>
                <span x-text="err" style="color:#dc2626;font-weight:600"></span>
            </div>
        </div>

        <!-- PREVIEW NOTA -->
        <div x-show="tab !== 'SUP' && tab !== 'TTD' && view === 'print' && cur" x-cloak>
            <div class="po-row">
                <button type="button" @click="view = 'list'" class="po-btn">Kembali ke daftar</button>
                <a :href="cur?.nota_url" target="_blank" class="po-btn on">Cetak nota</a>
            </div>
            <div class="po-box">
                <h2 style="text-align:center;margin:0" x-text="({ WJY: 'PO WJY', WHN: 'PT Wahana Plywood Indah', WPINDUS: 'PT Wijaya Plywood Industri', 'P.EDY': 'Eddy Angkawijaya' }[cur?.kode_unit] || 'PT Wijaya Plywood Industri')"></h2>
                <h3 style="text-align:center;margin:4px 0 14px">PURCHASE ORDER</h3>
                <p>No: <span x-text="cur?.no_po"></span><br>Kepada: <b x-text="cur?.nama_supplier"></b><template x-if="supplierAlamat(cur?.akuntansi_supplier_id, cur?.nama_supplier)"><span><br>Alamat Supplier: <span x-text="supplierAlamat(cur?.akuntansi_supplier_id, cur?.nama_supplier)"></span></span></template><template x-if="cur?.alamat"><span><br>Alamat Pengiriman: <span x-text="cur.alamat"></span></span></template></p>
                <table class="po-tbl" style="margin-top:10px">
                    <thead>
                        <tr><th>No</th><th>Nama barang</th><th>Banyak</th><th class="po-num">Harga</th><th class="po-num">Total</th><th>Keterangan</th></tr>
                    </thead>
                    <tbody>
                        <template x-for="(it, i) in (cur?.items || [])" :key="i">
                            <tr>
                                <td x-text="i + 1"></td>
                                <td x-text="it.nama_barang"></td>
                                <td x-text="Number(it.qty).toLocaleString('id-ID') + ' ' + it.satuan"></td>
                                <td class="po-num" x-text="rp(it.harga)"></td>
                                <td class="po-num" x-text="rp(it.total)"></td>
                                <td x-text="it.ket_item || '-'"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
                <p class="po-num" style="margin-top:10px">
                    Subtotal <span x-text="rp(cur?.total)"></span><br>
                    <template x-if="cur?.ppn">
                        <span>PPN 11% <span x-text="rp((cur?.total || 0) * 0.11)"></span><br></span>
                    </template>
                    <b>Total <span x-text="rp(cur ? grandTotal(cur) : 0)"></span></b>
                </p>
                <p>Pembayaran: <span x-text="cur?.termin_pembayaran || '-'"></span></p>
                <div style="margin-top:14px;padding-top:12px;border-top:1px solid #e5e7eb;font-size:13px;" class="dark:border-gray-700">
                    <div>
                        <b>Status Validasi:</b>
                        <span x-show="cur?.status === 'acc'" style="background:#dcfce7;color:#166534;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:700;margin-left:6px;">ACC</span>
                        <span x-show="cur?.status === 'tolak'" style="background:#fee2e2;color:#991b1b;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:700;margin-left:6px;">TOLAK</span>
                        <span x-show="!cur?.status" style="background:#f3f4f6;color:#4b5563;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;margin-left:6px;">Pending</span>
                    </div>
                    <div x-show="cur?.status_keterangan" style="margin-top:6px;">
                        <b>Keterangan Validasi:</b> <span x-text="cur?.status_keterangan"></span>
                    </div>
                    <div x-show="cur?.status_bukti_url" style="margin-top:8px;">
                        <div style="font-weight:600;font-size:12px;margin-bottom:4px;">Bukti Lampiran (klik untuk perbesar):</div>
                        <img :src="cur?.status_bukti_url" @click="buktiModalUrl = cur.status_bukti_url" alt="Bukti Lampiran" style="max-height:80px;border-radius:8px;border:1px solid #d1d5db;cursor:pointer;object-fit:cover;">
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL VALIDASI PO -->
        <div x-show="statusModal" x-cloak style="position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.55);backdrop-filter:blur(4px);">
            <div @click.self="statusModal = false" style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;padding:16px;">
            <div class="po-box" style="max-width:480px;width:100%;margin:0;padding:24px;box-shadow:0 20px 25px -5px rgba(0,0,0,0.15),0 8px 10px -6px rgba(0,0,0,0.1);">
                <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;padding-bottom:12px;border-bottom:1px solid #e5e7eb;" class="dark:border-gray-700">
                    <div>
                        <div style="font-weight:700;font-size:16px;">Validasi PO</div>
                        <div style="font-size:12px;color:#6b7280;" x-text="statusTarget?.no_po || ''"></div>
                    </div>
                    <button type="button" @click="statusModal = false" class="po-btn" style="min-height:32px;padding:0 10px;">✕</button>
                </div>

                <template x-if="statusTarget?.status">
                    <div style="font-size:13px;line-height:1.7;">
                        <div style="margin-bottom:8px;">
                            <span style="color:#6b7280;">Status:</span>
                            <span x-show="statusTarget.status === 'acc'" style="background:#dcfce7;color:#166534;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:700;margin-left:6px;">ACC</span>
                            <span x-show="statusTarget.status === 'tolak'" style="background:#fee2e2;color:#991b1b;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:700;margin-left:6px;">TOLAK</span>
                        </div>
                        <div style="margin-bottom:8px;">
                            <div style="color:#6b7280;font-size:12px;font-weight:600;">Keterangan</div>
                            <div style="margin-top:2px;" x-text="statusTarget.status_keterangan || '-'"></div>
                        </div>
                        <div x-show="statusTarget.status_bukti_url" style="margin-top:10px;">
                            <a :href="statusTarget.status_bukti_url" target="_blank" class="po-btn soft">Lihat Bukti Lampiran</a>
                        </div>
                        <div style="display:flex;justify-content:flex-end;margin-top:20px;padding-top:12px;border-top:1px solid #e5e7eb;" class="dark:border-gray-700">
                            <button type="button" @click="statusModal = false" class="po-btn">Tutup</button>
                        </div>
                    </div>
                </template>

                <template x-if="!statusTarget?.status">
                    <div style="display:flex;flex-direction:column;gap:14px;">
                        <div>
                            <div style="font-weight:600;font-size:12px;color:#4b5563;margin-bottom:6px;">Keputusan Validasi</div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                                <button type="button" @click="statusForm.status = 'acc'"
                                    class="po-btn"
                                    :style="statusForm.status === 'acc' ? 'background:#16a34a;border-color:#16a34a;color:#fff;' : ''">
                                    ✓ ACC
                                </button>
                                <button type="button" @click="statusForm.status = 'tolak'"
                                    class="po-btn"
                                    :style="statusForm.status === 'tolak' ? 'background:#dc2626;border-color:#dc2626;color:#fff;' : ''">
                                    ✕ Tolak
                                </button>
                            </div>
                        </div>
                        <label class="po-lbl">
                            Keterangan (di-ACC / ditolak)
                            <textarea x-model="statusForm.keterangan" rows="3" placeholder="Ketik alasan atau catatan validasi..." class="po-inp" style="padding:10px 12px;min-height:84px;resize:vertical;"></textarea>
                        </label>
                        <label class="po-lbl">
                            Upload Bukti (Opsional)
                            <input type="file" wire:model="statusBuktiFile" class="po-inp" style="padding:7px 10px;">
                        </label>
                        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:6px;padding-top:12px;border-top:1px solid #e5e7eb;" class="dark:border-gray-700">
                            <button type="button" @click="statusModal = false" class="po-btn">Batal</button>
                            <button type="button" @click="submitStatus()" :disabled="saving" class="po-btn on" x-text="saving ? 'Menyimpan...' : 'Simpan Validasi'"></button>
                        </div>
                    </div>
                </template>
            </div>
            </div>
        </div>
        <!-- MODAL LIGHTBOX BUKTI LAMPIRAN -->
        <div x-show="buktiModalUrl" x-cloak style="position:fixed;inset:0;z-index:9999;background:rgba(15,23,42,0.75);backdrop-filter:blur(4px);">
            <div @click.self="buktiModalUrl = null" style="display:flex;align-items:center;justify-content:center;width:100%;height:100%;padding:16px;">
                <div class="po-box" style="max-width:720px;width:100%;margin:0;padding:16px;text-align:center;">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                        <span style="font-weight:700;">Bukti Lampiran</span>
                        <button type="button" @click="buktiModalUrl = null" class="po-btn" style="min-height:32px;padding:0 10px;">✕</button>
                    </div>
                    <img :src="buktiModalUrl" alt="Bukti Lampiran" style="max-width:100%;max-height:75vh;border-radius:8px;margin:0 auto;display:block;">
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
