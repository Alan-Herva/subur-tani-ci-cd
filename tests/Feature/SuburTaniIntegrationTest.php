<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuburTaniIntegrationTest extends TestCase
{
    use RefreshDatabase;

    // 1. Integrasi Login User -> Dashboard -> Katalog Produk
    public function test_alur_login_user_dan_menampilkan_produk_di_dashboard(): void
    {
        $user = User::factory()->create([
            'name' => 'Budi Petani',
            'email' => 'budi@suburtani.test',
            'role' => 'user',
        ]);

        Product::create([
            'nama' => 'Pupuk Urea',
            'deskripsi' => 'Pupuk untuk pertumbuhan daun',
            'harga' => 120000,
            'stok' => 25,
        ]);

        // Step 1: Login user
        $loginResponse = $this->post('/login', [
            'email' => 'budi@suburtani.test',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $loginResponse->assertRedirect('/dashboard');

        // Step 2: Buka dashboard dan verifikasi produk tampil
        $dashboardResponse = $this->get('/dashboard');

        $dashboardResponse->assertStatus(200);
        $dashboardResponse->assertSee('Budi Petani');
        $dashboardResponse->assertSee('Pupuk Urea');
        $dashboardResponse->assertSee('Rp120.000');
        $dashboardResponse->assertSee('Beli Sekarang');
    }

    // 2. Integrasi Login Admin -> Middleware Admin -> CRUD Produk (Tambah, Lihat, Ubah, Hapus)
    public function test_alur_admin_login_tambah_ubah_dan_hapus_produk(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@suburtani.test',
            'role' => 'admin',
        ]);

        // Step 1: Login admin (otomatis diarahkan ke halaman kelola produk)
        $loginResponse = $this->post('/login', [
            'email' => 'admin@suburtani.test',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($admin);
        $loginResponse->assertRedirect(route('products.index'));

        // Step 2: Tambah produk baru
        $this->post('/products', [
            'nama' => 'Pupuk NPK',
            'deskripsi' => 'Pupuk lengkap untuk tanaman',
            'harga' => 100000,
            'stok' => 20,
        ])->assertRedirect(route('products.index'));

        $product = Product::where('nama', 'Pupuk NPK')->firstOrFail();

        // Step 3: Cek produk tampil di halaman daftar produk admin
        $this->get('/products')
            ->assertStatus(200)
            ->assertSee('Pupuk NPK');

        // Step 4: Ubah data produk
        $this->put("/products/{$product->id}", [
            'nama' => 'Pupuk NPK Plus',
            'deskripsi' => 'Pupuk NPK formula baru',
            'harga' => 115000,
            'stok' => 35,
        ])->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'nama' => 'Pupuk NPK Plus',
            'stok' => 35,
        ]);

        // Step 5: Hapus produk
        $this->delete("/products/{$product->id}")
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    // 3. Integrasi Form Beli -> Simpan Transaksi -> Pengurangan Stok -> Halaman Riwayat Transaksi
    public function test_alur_transaksi_pembelian_hingga_tampil_di_riwayat(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $product = Product::create([
            'nama' => 'Pupuk Kompos',
            'deskripsi' => 'Pupuk organik alami',
            'harga' => 80000,
            'stok' => 15,
        ]);

        // Step 1: User membuka halaman form pembelian produk
        $this->actingAs($user)
            ->get("/transaksi/create/{$product->id}")
            ->assertStatus(200)
            ->assertSee('Pupuk Kompos');

        // Step 2: User melakukan pembelian 3 karung
        $this->actingAs($user)
            ->post('/transaksi/store', [
                'product_id' => $product->id,
                'jumlah' => 3,
            ])
            ->assertRedirect('/dashboard');

        // Verifikasi stok berkurang di database (15 - 3 = 12)
        $this->assertEquals(12, $product->fresh()->stok);

        // Step 3: User membuka halaman riwayat pembelian dan melihat data transaksi
        $riwayatResponse = $this->actingAs($user)->get('/transaksi');

        $riwayatResponse->assertStatus(200);
        $riwayatResponse->assertSee('Pupuk Kompos');
        $riwayatResponse->assertSee('3');
        $riwayatResponse->assertSee('Rp240.000');
    }
}
