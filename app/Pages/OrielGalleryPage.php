<?php

namespace App\Pages;

use Illuminate\Support\Facades\Storage;
use Oriel\Oriel\Page;
use Oriel\Oriel\Schema\Component;
use Oriel\Oriel\Schema\Components\Fields\FileUpload;
use Oriel\Oriel\Schema\Components\Form;
use Oriel\Oriel\Schema\Components\Section;

/**
 * The whole file upload on one form. An avatar with the image editor and a circle, a
 * reorderable grid of photos that can be opened and downloaded, a banner that must be 16:9 and
 * opens the editor when it is not, and a private contract PDF delivered by a signed URL.
 * Nothing here touches the database: the claimed files are the state, and the form is filled
 * from the disk.
 */
class OrielGalleryPage extends Page
{
    protected static ?string $title = 'Oriel Gallery';

    protected static ?string $navigationLabel = 'File upload';

    protected static ?string $navigationIcon = 'text-cursor-input';

    protected static ?string $navigationGroup = 'Components';

    protected static ?int $navigationSort = 200;

    public const DIRECTORY = 'gallery';

    /** The disk each field is claimed onto and read back from. */
    public const array DISKS = ['avatar' => 'public', 'photos' => 'public', 'banner' => 'public', 'contract' => 'local'];

    /**
     * @return array<Component>
     */
    protected function content(): array
    {
        return [
            Section::make('Gallery')
                ->description('Uploads that are cropped, reordered, opened and downloaded')
                ->schema([self::form()]),
        ];
    }

    public static function form(): Form
    {
        return Form::make(route('oriel-gallery.store', absolute: false))
            ->submitLabel('Save gallery')
            ->schema(array_values(self::fields()))
            ->fill(self::stored());
    }

    /**
     * Shared with the upload route, which validates what each field declares.
     *
     * @return array<string, FileUpload>
     */
    private static function fields(): array
    {
        $upload = fn (): string => route('oriel-gallery.upload', absolute: false);
        // Named types, never image/*: that would accept an SVG, which carries script.
        $images = ['image/png', 'image/jpeg', 'image/webp'];

        return [
            'avatar' => FileUpload::make('avatar')
                ->label('Avatar')
                ->uploadUrl($upload)
                ->disk(self::DISKS['avatar'])
                ->avatar()
                ->acceptedFileTypes($images)
                ->imageEditor()
                ->circleCropper()
                ->imageEditorAspectRatioOptions(['1:1', '16:9', null])
                ->maxSize(2048),
            'photos' => FileUpload::make('photos')
                ->label('Photos')
                ->helperText('Drag a photo by its grip, or use the arrows. Up to six, 4 MB each.')
                ->uploadUrl($upload)
                ->disk(self::DISKS['photos'])
                ->image()
                ->acceptedFileTypes([...$images, 'image/gif'])
                ->multiple()
                ->maxFiles(6)
                ->maxSize(4096)
                ->reorderable()
                ->openable()
                ->downloadable()
                ->imageEditor()
                ->panelLayout('grid')
                ->maxParallelUploads(2),
            'banner' => FileUpload::make('banner')
                ->label('Banner')
                ->helperText('16:9. A picture of another shape opens the editor.')
                ->uploadUrl($upload)
                ->disk(self::DISKS['banner'])
                ->image()
                ->acceptedFileTypes($images)
                ->imageAspectRatio('16:9')
                ->automaticallyOpenImageEditorForAspectRatio()
                ->automaticallyResizeImagesMode('contain')
                ->automaticallyResizeImagesToWidth(1280)
                ->maxSize(4096),
            'contract' => FileUpload::make('contract')
                ->label('Contract')
                ->helperText('A private PDF, opened and downloaded through a signed link.')
                ->uploadUrl($upload)
                ->disk(self::DISKS['contract'])
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf'])
                ->maxSize(2048)
                ->openable()
                ->downloadable()
                ->extraInputAttributes(['data-testid' => 'contract-control', 'data-demo-bag' => 'input']),
        ];
    }

    /** The declared field the upload route validates against, or null for a name the gallery does not have. */
    public static function field(string $name): ?FileUpload
    {
        return self::fields()[$name] ?? null;
    }

    /**
     * What the disk holds, as the record would: one path for a single field, a list for the
     * multiple one, keyed by the field.
     *
     * @return array<string, mixed>
     */
    private static function stored(): array
    {
        $state = [];

        foreach (self::DISKS as $field => $disk) {
            $files = collect(Storage::disk($disk)->files(self::DIRECTORY.'/'.$field))->sort()->values()->all();

            if ($files === []) {
                continue;
            }

            $state[$field] = $field === 'photos' ? $files : $files[0];
        }

        return $state;
    }
}
