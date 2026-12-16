<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuburTaniTest extends TestCase
{
    use RefreshDatabase;

    // 1. Admin berhasil menambahkan produk baru
    public function test_admin_dapat_menambah_produk_baru(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->post('/products', [
            'nama' => 'Pupuk Urea',
            'deskripsi' => 'Pupuk untuk pertumbuhan daun tanaman',
            'harga' => 120000,
            'stok' => 50,
        ]);

        $response->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('products', [
            'nama' => 'Pupuk Urea',
            'harga' => 120000,
            'stok' => 50,
        ]);
    }

    // 2. User biasa ditolak mengakses halaman kelola produk admin
    public function test_user_biasa_tidak_bisa_mengakses_halaman_admin(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $response = $this->actingAs($user)->get('/products');

        $response->assertStatus(403);
    }

    // 3. Pembelian valid berhasil mengurangi stok produk
    public function test_pembelian_berhasil_mengurangi_stok_produk(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $product = Product::create([
            'nama' => 'Pupuk NPK',
            'deskripsi' => 'Pupuk lengkap untuk tanaman',
            'harga' => 50000,
            'stok' => 10,
        ]);

        $response = $this->actingAs($user)->post('/transaksi/store', [
            'product_id' => $product->id,
            'jumlah' => 3,
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertEquals(7, $product->fresh()->stok);
    }

    // 4. Total harga transaksi dihitung sesuai harga dikali jumlah
    public function test_perhitungan_total_harga_transaksi_benar(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $product = Product::create([
            'nama' => 'Pupuk Kompos',
            'deskripsi' => 'Pupuk organik alami',
            'harga' => 80000,
            'stok' => 20,
        ]);

        $this->actingAs($user)->post('/transaksi/store', [
            'product_id' => $product->id,
            'jumlah' => 4,
        ]);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'product_id' => $product->id,
            'jumlah' => 4,
            'total_harga' => 320000,
        ]);
    }

    // 5. Pembelian gagal jika jumlah beli melebihi stok yang tersedia
    public function test_pembelian_gagal_jika_stok_tidak_mencukupi(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        $product = Product::create([
            'nama' => 'Pupuk ZA',
            'deskripsi' => 'Pupuk pembentuk klorofil',
            'harga' => 110000,
            'stok' => 5,
        ]);

        $response = $this->actingAs($user)->post('/transaksi/store', [
            'product_id' => $product->id,
            'jumlah' => 10,
        ]);

        $response->assertSessionHas('error', 'Stok produk tidak mencukupi!');
        $this->assertEquals(5, $product->fresh()->stok);
        $this->assertDatabaseCount('transactions', 0);
    }
}
