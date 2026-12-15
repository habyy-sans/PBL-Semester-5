<?php

namespace App\Http\Controllers\Admin;

use App\Models\KategoriMenu;
use App\Models\MenuProduk;
use App\Models\VarianMenu;
use App\Services\AdminMasterSyncService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class MenuProdukController extends MasterDataController
{
    public function __construct(
        private readonly AdminMasterSyncService $sync,
    ) {}

    /** Path gambar lama yang harus dihapus setelah update berhasil. */
    private ?string $oldImagePath = null;

    protected string $modelClass = MenuProduk::class;

    protected string $title = 'Menu Produk';

    protected string $description = 'Kelola daftar produk siap jual beserta kategori, harga dasar, dan kelengkapan variannya.';

    protected string $routeName = 'admin.menu-produk';

    protected array $fields = [
        [
            'name' => 'kategori_menu_id',
            'label' => 'Kategori menu',
            'type' => 'select',
            'required' => true,
            'optionsModel' => KategoriMenu::class,
            'optionValue' => 'kategori_menu_id',
            'optionLabel' => 'nama_kategori',
            'exists' => ['table' => 'kategori_menu', 'column' => 'kategori_menu_id'],
        ],
        [
            'name' => 'nama_menu',
            'label' => 'Nama menu',
            'required' => true,
            'max' => 150,
            'uniqueCaseInsensitive' => true,
            'placeholder' => 'Contoh: Caramel Latte',
        ],
        [
            'name' => 'harga_jual',
            'label' => 'Harga dasar',
            'type' => 'number',
            'required' => true,
            'min' => 0,
            'max' => '999999999.99',
            'step' => 'any',
            'help' => 'Harga jual standar sebelum ditambah selisih harga varian.',
        ],
        [
            'name' => 'gambar',
            'label' => 'Gambar menu',
            'type' => 'image',
            'required' => false,
            'virtual' => true,
            'help' => 'Format JPG, PNG, atau WebP, maksimal 2 MB. Boleh dikosongkan.',
        ],
        [
            'name' => 'buat_varian_default',
            'label' => 'Buat varian default "Regular" secara otomatis',
            'type' => 'checkbox',
            'default' => true,
            'virtual' => true,
            'help' => 'Kasir POS membutuhkan minimal 1 varian agar menu dapat dipilih dan dipasangi resep.',
        ],
    ];

    protected array $columns = [
        ['label' => 'Gambar', 'field' => 'gambar_url', 'format' => 'thumb'],
        ['label' => 'Menu Produk', 'field' => 'nama_menu', 'sort' => 'nama_menu'],
        ['label' => 'Kategori', 'field' => 'kategori.nama_kategori'],
        ['label' => 'Harga Dasar', 'field' => 'harga_jual', 'format' => 'currency', 'align' => 'right', 'sort' => 'harga_jual'],
        [
            'label' => 'Varian',
            'field' => 'varian_count',
            'format' => 'count',
            'align' => 'right',
            'linkRoute' => 'admin.varian-menu.index',
            'linkParam' => 'menu_id',
            'warnZero' => 'Perlu varian',
        ],
    ];

    protected array $searchable = ['nama_menu'];

    protected array $filters = [
        'kategori_menu_id' => [
            'label' => 'Kategori',
            'column' => 'kategori_menu_id',
            'model' => KategoriMenu::class,
            'optionValue' => 'kategori_menu_id',
            'optionLabel' => 'nama_kategori',
        ],
    ];

    protected array $sortable = ['nama_menu', 'harga_jual'];

    protected array $with = ['kategori'];

    protected array $withCount = ['varian'];

    protected array $dependents = ['varian'];

    protected array $dependentLabels = [
        'varian' => 'varian menu',
    ];

    protected function extraFormData(?Model $record = null): array
    {
        if ($record === null) {
            return [
                'recipeIngredients' => $this->sync->ingredientCatalogPayload(),
                'hasDefaultVariant' => false,
            ];
        }

        /** @var MenuProduk $record */
        $varian = $this->defaultVariant($record);

        // Menu yang belum punya varian tetap melihat form yang sama seperti "Tambah":
        // centang "Buat varian default" + bagian resep. Varian dibuat saat disimpan.
        if ($varian === null) {
            return [
                'recipeIngredients' => $this->sync->ingredientCatalogPayload(),
                'hasDefaultVariant' => false,
            ];
        }

        return [
            'recipeIngredients' => $this->sync->ingredientCatalogPayload(),
            'hasDefaultVariant' => true,
            'recipeVariantName' => $varian->nama_varian,
            'existingRecipeRows' => $varian->resep
                ->map(fn ($resep): array => [
                    'bahan_id' => (string) $resep->bahan_id,
                    'jumlah_bahan' => rtrim(rtrim(number_format((float) $resep->jumlah_bahan, 3, '.', ''), '0'), '.'),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * Varian pertama menu memegang resep (sama seperti yang dibaca kasir POS).
     */
    private function defaultVariant(MenuProduk $menu): ?VarianMenu
    {
        return $menu->varian()->with('resep')->orderBy('varian_id')->first();
    }

    protected function validatedData(Request $request, ?Model $record = null): array
    {
        $validated = parent::validatedData($request, $record);

        $request->validate(
            ['gambar' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']],
            [
                'gambar.uploaded' => 'Gambar gagal diunggah. Pastikan ukurannya tidak lebih dari 2 MB.',
                'gambar.image' => 'File harus berupa gambar.',
                'gambar.mimes' => 'Format gambar harus JPG, PNG, atau WebP.',
                'gambar.max' => 'Ukuran gambar maksimal 2 MB.',
            ],
            ['gambar' => 'gambar menu'],
        );

        $validated['gambar_file'] = $request->file('gambar');
        $validated['hapus_gambar'] = $request->boolean('hapus_gambar');

        if ($record === null) {
            $wantsRecipe = (bool) ($validated['buat_varian_default'] ?? false);
        } else {
            /** @var MenuProduk $record */
            $wantsRecipe = $this->defaultVariant($record) !== null
                || (bool) ($validated['buat_varian_default'] ?? false);
        }

        $validated['recipe_items'] = $wantsRecipe ? $this->validatedRecipeItems($request) : [];

        return $validated;
    }

    /**
     * @return array<int, array{bahan_id: string, jumlah_bahan: string}>
     */
    private function validatedRecipeItems(Request $request): array
    {
        $rawItems = $request->input('recipe_items', []);
        $nonEmptyRows = [];

        if (is_array($rawItems)) {
            foreach ($rawItems as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $bahanId = trim((string) ($row['bahan_id'] ?? ''));
                $jumlah = trim((string) ($row['jumlah_bahan'] ?? ''));

                if ($bahanId !== '' || $jumlah !== '') {
                    $nonEmptyRows[$index] = [
                        'bahan_id' => $bahanId,
                        'jumlah_bahan' => $jumlah,
                    ];
                }
            }
        }

        if ($nonEmptyRows === []) {
            return [];
        }

        $recipeData = Validator::make(
            ['recipe_items' => $nonEmptyRows],
            [
                'recipe_items.*.bahan_id' => ['required', 'integer', 'distinct', Rule::exists('bahan_baku', 'bahan_id')],
                'recipe_items.*.jumlah_bahan' => ['required', 'numeric', 'gt:0', 'max:999999999.999'],
            ],
            [
                'recipe_items.*.bahan_id.required' => 'Pilih bahan baku pada baris resep yang diisi.',
                'recipe_items.*.bahan_id.distinct' => 'Bahan baku tidak boleh sama pada dua baris resep.',
                'recipe_items.*.jumlah_bahan.required' => 'Masukkan jumlah takaran bahan baku.',
                'recipe_items.*.jumlah_bahan.numeric' => 'Jumlah takaran bahan baku harus berupa angka.',
                'recipe_items.*.jumlah_bahan.gt' => 'Takaran bahan baku harus lebih dari 0.',
            ],
        )->validate();

        return array_values($recipeData['recipe_items']);
    }

    protected function persistableData(array $validated, ?Model $record = null): array
    {
        $data = parent::persistableData($validated, $record);
        $file = $validated['gambar_file'] ?? null;

        if ($file instanceof UploadedFile) {
            $data['gambar'] = $file->store('menu-produk', config('filesystems.menu_image_disk'));
            $this->oldImagePath = $record?->gambar;
        } elseif ($record !== null && ($validated['hapus_gambar'] ?? false) && $record->gambar) {
            $data['gambar'] = null;
            $this->oldImagePath = $record->gambar;
        }

        return $data;
    }

    protected function afterUpdate(Model $record, array $validated): void
    {
        // Hapus file lama hanya setelah update database berhasil.
        if ($this->oldImagePath) {
            Storage::disk(config('filesystems.menu_image_disk'))->delete($this->oldImagePath);
        }

        $items = $validated['recipe_items'] ?? [];

        /** @var MenuProduk $record */
        $varian = $this->defaultVariant($record);

        // Menu lama yang belum punya varian: buat "Regular" bila dicentang di form edit.
        if ($varian === null && ($validated['buat_varian_default'] ?? false)) {
            $varian = $this->sync->createDefaultVariantForMenu($record);
        }

        if ($items !== [] && $varian !== null) {
            $this->sync->syncRecipeForVariant($varian, $items);
        }
    }

    protected function afterDelete(Model $model): void
    {
        /** @var MenuProduk $model */
        if ($model->gambar) {
            Storage::disk(config('filesystems.menu_image_disk'))->delete($model->gambar);
        }
    }

    protected function afterStore(Model $record, Request $request, array $validated): ?RedirectResponse
    {
        if (! ($validated['buat_varian_default'] ?? false)) {
            return null;
        }

        /** @var MenuProduk $record */
        $varian = $this->sync->createDefaultVariantForMenu($record);
        $recipeItems = $validated['recipe_items'] ?? [];

        if ($recipeItems !== []) {
            $count = $this->sync->syncRecipeForVariant($varian, $recipeItems);

            return redirect()
                ->route($this->routeName.'.index')
                ->with('success', "Menu {$record->nama_menu}, varian \"Regular\", dan {$count} bahan resep berhasil disimpan.")
                ->with('success_action_label', 'Ubah Resep')
                ->with('success_action_url', route('admin.resep-menu.builder', $varian));
        }

        return redirect()
            ->route($this->routeName.'.index')
            ->with('success', "Menu {$record->nama_menu} beserta varian default \"Regular\" berhasil ditambahkan.")
            ->with('success_action_label', 'Atur Resep Menu')
            ->with('success_action_url', route('admin.resep-menu.builder', $varian));
    }
}
