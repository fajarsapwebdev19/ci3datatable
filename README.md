# Dokumentasi CI3 DataTables Server-Side

Dokumentasi ini menjelaskan cara memakai library `Ci3datatable` untuk CodeIgniter 3, mulai dari frontend DataTables, backend controller, model raw SQL, sampai antisipasi masalah kolom `visible: false`.

---

## 1. Struktur File

Library:

```text
application/libraries/Ci3datatable.php
```

Model contoh:

```text
application/models/Aset_model.php
```

Controller contoh:

```text
application/controllers/Common/Commontest.php
```

View / JavaScript:

```text
application/views/...
```

---

## 2. Load Library dan Model

Di controller:

```php
public function __construct()
{
    parent::__construct();

    $this->load->library('ci3datatable');
    $this->load->model('Aset_model', 'aset_model');
}
```

Jika belum autoload database:

```php
$this->load->database();
```

---

## 3. Konsep Utama Library

Library membedakan mode dari parameter `of()`:

### Query Builder

```php
$query = $this->db
    ->select('*')
    ->from('users');

$this->ci3datatable->of($query);
```

Karena parameter adalah object Query Builder, mode menjadi:

```text
builder
```

### Raw SQL

```php
$sql = "SELECT * FROM users";

$this->ci3datatable->of($sql);
```

Karena parameter adalah string SQL, mode menjadi:

```text
raw
```

Untuk raw SQL dengan binding:

```php
$this->ci3datatable
    ->of($sql)
    ->rawBindings($bindings);
```

---

## 4. Model Raw SQL dengan Optional Filter

Contoh query aset:

```sql
SELECT
  a.no as id_aset,
  a.kode_aktiva,
  a.`Pengelompokan Aktiva Tetap` AS kategori,
  a.`Jenis Aktiva Tetap` AS jenis,
  a.`Merek` AS merek,
  a.`Tipe` AS tipe,
  a.`Serial Number` AS serial_number,
  a.`Jumlah` AS jumlah,
  a.`Harga Perolehan` as harga_perolehan,
  DATE(a.`Tanggal Pembelian`) AS tanggal_pembelian,
  a.`Status` AS status,
  a.`Kondisi Aktiva` AS kondisi,
  a.`Cabang` AS cabang,
  a.`Detail Lokasi` AS detail_lokasi,
  b.nama AS penanggung_jawab
FROM `ga - aset` a
LEFT JOIN `hrd - karyawan` b ON b.recid = a.id_penanggung_jawab
```

Model:

```php
<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Aset_model extends CI_Model
{
    public function datatable_aset_raw($filter = [])
    {
        $where = [];
        $bindings = [];

        /*
        |--------------------------------------------------------------------------
        | WHERE DEFAULT
        |--------------------------------------------------------------------------
        */

        $where[] = "a.`Status` = ?";
        $bindings[] = "Ada";

        $where[] = "a.`Jumlah` > ?";
        $bindings[] = 0;

        /*
        |--------------------------------------------------------------------------
        | FILTER OPTIONAL
        |--------------------------------------------------------------------------
        */

        if (!empty($filter['kondisi'])) {
            if ($filter['kondisi'] == '1') {
                $where[] = "a.`Kondisi Aktiva` = ?";
                $bindings[] = "Baik";
            } else {
                $where[] = "a.`Kondisi Aktiva` = ?";
                $bindings[] = $filter['kondisi'];
            }
        }

        if (!empty($filter['cabang']) && $filter['cabang'] !== 'all') {
            $where[] = "a.`Cabang` = ?";
            $bindings[] = $filter['cabang'];
        }

        if (!empty($filter['kategori']) && $filter['kategori'] !== 'all') {
            $where[] = "a.`Pengelompokan Aktiva Tetap` = ?";
            $bindings[] = $filter['kategori'];
        }

        if (!empty($filter['lokasi']) && $filter['lokasi'] !== 'all') {
            $where[] = "a.`Detail Lokasi` = ?";
            $bindings[] = $filter['lokasi'];
        }

        $sql = "
            SELECT
                a.no AS recid,
                a.no AS id_aset,
                a.kode_aktiva,
                a.`Pengelompokan Aktiva Tetap` AS kategori,
                a.`Jenis Aktiva Tetap` AS jenis,
                a.`Merek` AS merek,
                a.`Tipe` AS tipe,
                a.`Serial Number` AS serial_number,
                a.`Jumlah` AS jumlah,
                a.`Harga Perolehan` AS harga_perolehan,
                DATE(a.`Tanggal Pembelian`) AS tanggal_pembelian,
                a.`Status` AS status,
                a.`Kondisi Aktiva` AS kondisi,
                a.`Cabang` AS cabang,
                a.`Detail Lokasi` AS detail_lokasi,
                b.nama AS penanggung_jawab
            FROM `ga - aset` a
            LEFT JOIN `hrd - karyawan` b
                ON b.recid = a.id_penanggung_jawab
        ";

        if (!empty($where)) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }

        return [
            'sql'      => $sql,
            'bindings' => $bindings,
        ];
    }
}
```

Catatan penting:

```php
$where[] = "a.`Jumlah` > ?";
$bindings[] = 0;
```

dipakai supaya data dengan `Jumlah = 0` tidak tampil.

---

## 5. Controller Raw SQL

```php
public function test_dt()
{
    $filter = [
        'cabang'   => $this->input->post('cabang'),
        'kategori' => $this->input->post('kategori'),
        'lokasi'   => $this->input->post('lokasi'),
        'kondisi'  => $this->input->post('kondisi'),
        'segment'  => $this->input->post('segment'),
    ];

    $datatable = $this->aset_model->datatable_aset_raw($filter);

    return $this->ci3datatable
        ->of($datatable['sql'])
        ->rawBindings($datatable['bindings'])
        ->indexColumn('no')
        ->columns([
            'no',
            'recid',
            'id_aset',
            'kode_aktiva',
            'kategori',
            'jenis',
            'merek',
            'tipe',
            'serial_number',
            'jumlah',
            'harga_perolehan',
            'tanggal_pembelian',
            'status',
            'kondisi',
            'cabang',
            'detail_lokasi',
            'penanggung_jawab'
        ])
        ->searchable([
            'kode_aktiva',
            'kategori',
            'jenis',
            'merek',
            'tipe',
            'serial_number',
            'jumlah',
            'harga_perolehan',
            'tanggal_pembelian',
            'status',
            'kondisi',
            'cabang',
            'detail_lokasi',
            'penanggung_jawab'
        ])
        ->orderable([
            'kode_aktiva',
            'kategori',
            'jenis',
            'merek',
            'tipe',
            'serial_number',
            'jumlah',
            'harga_perolehan',
            'tanggal_pembelian',
            'status',
            'kondisi',
            'cabang',
            'detail_lokasi',
            'penanggung_jawab'
        ])
        ->editColumn('harga_perolehan', function ($row) {
            return number_format((float) $row->harga_perolehan, 0, ',', '.');
        })
        ->editColumn('tanggal_pembelian', function ($row) {
            if (empty($row->tanggal_pembelian)) {
                return '';
            }

            return date('d/m/Y', strtotime($row->tanggal_pembelian));
        })
        ->toJson();
}
```

Catatan:

Jika frontend memakai:

```javascript
row.recid
```

maka SQL wajib mengirim alias:

```sql
a.no AS recid
```

---

## 6. HTML Table

Jumlah `<th>` pada `thead` dan `tfoot` harus sama dengan jumlah kolom di frontend DataTables.

```html
<table id="data-aset" class="table table-bordered table-striped w-100">
    <thead>
        <tr>
            <th>No</th>
            <th>Kode Aktiva</th>
            <th>Kategori</th>
            <th>Jenis</th>
            <th>Merek</th>
            <th>Tipe</th>
            <th>Serial Number</th>
            <th>Jumlah</th>
            <th>Harga Perolehan</th>
            <th>Tanggal Pembelian</th>
            <th>Status</th>
            <th>Kondisi</th>
            <th>Cabang</th>
            <th>Detail Lokasi</th>
            <th>Penanggung Jawab</th>
        </tr>
    </thead>
    <tfoot>
        <tr>
            <th>No</th>
            <th>Kode Aktiva</th>
            <th>Kategori</th>
            <th>Jenis</th>
            <th>Merek</th>
            <th>Tipe</th>
            <th>Serial Number</th>
            <th>Jumlah</th>
            <th>Harga Perolehan</th>
            <th>Tanggal Pembelian</th>
            <th>Status</th>
            <th>Kondisi</th>
            <th>Cabang</th>
            <th>Detail Lokasi</th>
            <th>Penanggung Jawab</th>
        </tr>
    </tfoot>
</table>
```

---

## 7. Frontend DataTables

Contoh lengkap:

```javascript
let data_aset = $("#data-aset").DataTable({
    processing: true,
    serverSide: true,
    pageLength: 50,
    lengthMenu: [
        [50, 100, 150, 200, 300, 400, 800, 1000],
        [50, 100, 150, 200, 300, 400, 800, 1000]
    ],
    responsive: false,
    scrollY: "450px",
    scrollCollapse: true,
    scrollX: true,
    paging: true,
    autoWidth: false,
    fixedHeader: true,
    fixedColumns: {
        leftColumns: 7
    },
    ajax: {
        url: "<?= base_url('common/commontest/test_dt?user_token=' . $user_token) ?>",
        type: "POST",
        data: function(d) {
            d.cabang = $("#filter_cabang").val() || cabang;
            d.kategori = $("#filter_kategori").val() || jenis;
            d.lokasi = $("#filter_lokasi").val();
            d.kondisi = $("#filter_status").val();
            d.segment = segment;

            applyFooterSearchToRequest('#data-aset', d);
        }
    },
    columns: [
        {
            data: "no",
            name: "no",
            orderable: false,
            searchable: false
        },
        {
            data: "kode_aktiva",
            name: "kode_aktiva",
            render: function(data, type, row) {
                if (type !== 'display') {
                    return data;
                }

                let base = "";

                if (segment == "ga") {
                    base = "https://appweb.mitrasinergi.co.id/msa/ga/gadatabaseasetnew/view?user_token=179d40af725aa0b602d85210203662bd&no=";
                } else if (segment == "region") {
                    base = "https://appweb.mitrasinergi.co.id/msa/region/databaseaset/view?user_token=179d40af725aa0b602d85210203662bd&no=";
                } else if (segment == "finance") {
                    base = "https://appweb.mitrasinergi.co.id/msa/finance/financedatabaseaset/view?user_token=179d40af725aa0b602d85210203662bd&no=";
                }

                return `<a href="${base}${row.recid}" target="_aset">${data}</a>`;
            }
        },
        { data: "kategori", name: "kategori" },
        { data: "jenis", name: "jenis" },
        { data: "merek", name: "merek" },
        { data: "tipe", name: "tipe" },
        { data: "serial_number", name: "serial_number" },
        { data: "jumlah", name: "jumlah" },
        {
            data: "harga_perolehan",
            name: "harga_perolehan",
            className: "text-right",
            visible: isNotRegion,
            searchable: isNotRegion
        },
        {
            data: "tanggal_pembelian",
            name: "tanggal_pembelian",
            className: "text-center",
            visible: isNotRegion,
            searchable: isNotRegion
        },
        { data: "status", name: "status" },
        { data: "kondisi", name: "kondisi" },
        { data: "cabang", name: "cabang" },
        { data: "detail_lokasi", name: "detail_lokasi" },
        { data: "penanggung_jawab", name: "penanggung_jawab" }
    ],
    order: [
        [2, "asc"]
    ],
    dom: '<"row pt-2 px-2"<"col-sm-12 col-md-auto"l><"col-sm-12 col-md"<"#toolbar.row justify-content-md-center">><"col-sm-12 col-md-auto"f>>rt<"row"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7"p>>',
    initComplete: function() {
        let api = this.api();

        $("#toolbar").html(`
            <select class="select_2_global col-md-4" id="filter_kategori" name="kategori">
                <option value="all">All Kategori</option>
                <?php foreach($jenis_aset as $j) : ?>
                    <option><?= $j->jenis; ?></option>
                <?php endforeach; ?>
            </select>
            &nbsp;
            <select class="select_2_global col-md-2" id="filter_cabang" name="cabang" ${disabled}>
                <option value="all">All Cabang</option>
                <?php foreach($cabang as $loc) : ?>
                    <option><?= $loc['nama_cabang'] ?></option>
                <?php endforeach; ?>
            </select>
            &nbsp;
            <select class="select_2_global col-md-2" id="filter_lokasi" name="lokasi">
                <option value="">All Lokasi</option>
            </select>
            &nbsp;
            <select class="select_2_global col-md-2" id="filter_status" name="status">
                <option value="">All Status & Kondisi</option>
                <option value="1">Ada & Baik</option>
            </select>
        `);

        if (cabang) {
            $("#filter_cabang").val(cabang).trigger('change.select2');
        }

        if (jenis) {
            $("#filter_kategori").val(jenis).trigger('change.select2');
        }

        select2global();

        buildFooterSearch('#data-aset', api);

        function loadLokasi() {
            let cabang = $('#filter_cabang').val();
            let jenis = $('#filter_kategori').val();

            let $select = $('#filter_lokasi');

            $select.html('<option value="">Sedang mencari data...</option>').trigger('change');

            $.ajax({
                url: '<?= base_url('common/commondatabaseaset/get_jenisaset?user_token='.$user_token); ?>',
                type: 'GET',
                dataType: 'json',
                data: {
                    cabang: cabang,
                    jenis: jenis
                },
                success: function(response) {
                    $select.empty();
                    $select.append('<option value="">All Lokasi</option>');

                    if (response.length) {
                        $.each(response, function(i, row) {
                            $select.append(`<option value="${row.lokasi}">${row.lokasi}</option>`);
                        });
                    }

                    $select.trigger('change');

                    hideLoading();
                }
            });
        }

        $('#filter_cabang, #filter_kategori').on('change', loadLokasi);

        loadLokasi();

        $("#filter_cabang, #filter_kategori, #filter_lokasi, #filter_status").on('change', function() {
            data_aset.ajax.reload();
        });
    }
});
```

---

## 8. Footer Search Aman untuk Kolom `visible: false`

Masalah utama jika memakai:

```javascript
$('#data-aset tfoot th').each(function(i) {
    data_aset.column(i).search(this.value).draw();
});
```

adalah index `i` bisa geser jika ada kolom `visible: false`.

Gunakan helper reusable berikut.

### 8.1 Helper Cari Index Kolom dari Request

```javascript
function getRequestColumnIndex(columns, columnName) {
    let foundIndex = -1;

    $.each(columns, function(i, col) {
        if (col.name === columnName || col.data === columnName) {
            foundIndex = i;
            return false;
        }
    });

    return foundIndex;
}
```

### 8.2 Helper Apply Footer Search ke Request DataTables

```javascript
function applyFooterSearchToRequest(tableSelector, d) {
    $(tableSelector)
        .find('tfoot .dt-footer-search')
        .each(function() {
            let columnName = $(this).data('column');
            let value = $(this).val();

            let index = getRequestColumnIndex(d.columns, columnName);

            if (index >= 0) {
                d.columns[index].search.value = value;
                d.columns[index].search.regex = false;
            }
        });
}
```

### 8.3 Helper Build Footer Search

```javascript
function buildFooterSearch(tableSelector, api) {
    api.columns().every(function(index) {
        let column = this;
        let setting = api.settings()[0].aoColumns[index];
        let footer = column.footer();

        if (!footer) {
            return;
        }

        let columnName = setting.name || setting.sName || setting.data || setting.mData;
        let title = $(footer).text().trim();

        $(footer).empty();

        if (!column.visible()) {
            return;
        }

        if (setting.bSearchable === false) {
            return;
        }

        $('<input>', {
            type: 'text',
            class: 'form-control form-control-sm dt-footer-search',
            placeholder: 'Cari ' + title,
            'data-column': columnName
        })
        .appendTo(footer)
        .on('keyup change clear', function() {
            api.ajax.reload();
        });
    });
}
```

### 8.4 Kenapa Ini Aman?

Karena input footer tidak lagi mengandalkan index `<tfoot th>`, tetapi mengirim search ke kolom berdasarkan `name/data`:

```text
columns[14][name] = penanggung_jawab
columns[14][search][value] = Nastain
```

Jadi walaupun ada kolom `visible: false` di tengah, search tetap masuk ke kolom yang benar.

---

## 9. Jika Ada Lebih Dari Satu Table

Jangan pakai selector global:

```javascript
$('.dt-footer-search')
```

Gunakan selector spesifik:

```javascript
applyFooterSearchToRequest('#data-aset', d);
applyFooterSearchToRequest('#data-karyawan', d);
```

Contoh table kedua:

```javascript
let data_karyawan = $("#data-karyawan").DataTable({
    processing: true,
    serverSide: true,
    ajax: {
        url: "<?= base_url('common/commontest/test_karyawan') ?>",
        type: "POST",
        data: function(d) {
            applyFooterSearchToRequest('#data-karyawan', d);
        }
    },
    columns: [
        { data: "no", name: "no", orderable: false, searchable: false },
        { data: "nama", name: "nama" },
        { data: "jabatan", name: "jabatan" },
        { data: "departemen", name: "departemen" }
    ],
    initComplete: function() {
        buildFooterSearch('#data-karyawan', this.api());
    }
});
```

---

## 10. Backend Library Harus Memproses Column Search

Pastikan di `Ci3datatable.php` bagian `toJson()` masih memanggil:

```php
$this->applySearch($query);
$this->applyColumnSearch($query);
```

Jika `applyColumnSearch()` dimatikan, footer search tidak akan berpengaruh di server-side mode.

---

## 11. Antisipasi Column `visible: false`

### Jangan pindah array `columns`

Lebih baik jangan memindahkan kolom `visible:false` ke belakang secara otomatis, karena `<thead>`, `<tfoot>`, `fixedColumns`, dan order index bisa tidak sinkron.

Tetap gunakan urutan asli:

```javascript
columns: [
    { data: "no", name: "no" },
    { data: "kode_aktiva", name: "kode_aktiva" },
    ...
    {
        data: "harga_perolehan",
        name: "harga_perolehan",
        visible: isNotRegion
    },
    {
        data: "tanggal_pembelian",
        name: "tanggal_pembelian",
        visible: isNotRegion
    },
    ...
]
```

### Jangan filter berdasarkan index footer manual

Hindari:

```javascript
data_aset.column(i).search(value).draw();
```

Gunakan:

```javascript
applyFooterSearchToRequest('#data-aset', d);
```

### Pastikan semua columns punya `name`

```javascript
{ data: "penanggung_jawab", name: "penanggung_jawab" }
```

### Pastikan backend `columns()` sesuai `data/name` frontend

```php
->columns([
    'no',
    'recid',
    'id_aset',
    'kode_aktiva',
    'kategori',
    'jenis',
    'merek',
    'tipe',
    'serial_number',
    'jumlah',
    'harga_perolehan',
    'tanggal_pembelian',
    'status',
    'kondisi',
    'cabang',
    'detail_lokasi',
    'penanggung_jawab'
])
```

Kolom yang hanya dipakai internal, seperti `recid`, boleh dimasukkan ke `columns()` backend selama juga dikirim dari SQL.

---

## 12. Debug Payload

Di browser DevTools:

```text
Network -> request DataTables -> Payload
```

Untuk footer search `Penanggung Jawab`, payload yang benar:

```text
columns[14][data] = penanggung_jawab
columns[14][name] = penanggung_jawab
columns[14][search][value] = Nastain
```

Jika value masuk ke:

```text
columns[12][search][value]
```

berarti search masih masuk ke kolom `cabang`.

---

## 13. Debug SQL Raw

Untuk debug query raw sementara di library:

```php
protected function getRows($query)
{
    if ($this->mode === 'builder') {
        return $query->get()->result();
    }

    $sql = $this->buildRawSql($query, true, true);

    echo '<pre>';
    echo $sql;
    print_r($query['bindings']);
    die;

    return $this->db->query($sql, $query['bindings'])->result();
}
```

Hapus debug setelah selesai.

---

## 14. Ringkasan Best Practice

1. Gunakan `name` di semua column DataTables.
2. Jangan gunakan `column(i).search()` berdasarkan index footer manual.
3. Untuk footer search server-side, isi `d.columns[index].search.value` berdasarkan `name/data`.
4. Jangan pindahkan urutan `columns` jika `thead/tfoot` masih statis.
5. Untuk filter toolbar seperti `cabang`, `kategori`, `lokasi`, gunakan custom parameter AJAX.
6. Untuk filter per kolom, gunakan footer search helper.
7. Untuk raw SQL, semua filter optional wajib pakai `?` dan `rawBindings()`.
8. Untuk data jumlah, gunakan `a.Jumlah > 0`.
9. Jika `GET`, library bisa dibuat all data. Jika `POST`, gunakan `length`.
10. Jika ada lebih dari satu table, selalu pakai selector table spesifik.
