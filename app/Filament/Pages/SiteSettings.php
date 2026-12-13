<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\PriceConverter;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class SiteSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog';

    protected static ?string $navigationGroup = 'Настройки';

    protected static ?string $navigationLabel = 'Настройки сайта';

    protected static ?string $title = 'Настройки сайта';

    protected static ?string $slug = 'site-settings';

    protected static ?int $navigationSort = 90;

    protected static string $view = 'filament.pages.site-settings';

    public $usd_uah_rate;

    public function mount(): void
    {
        $this->form->fill([
            'usd_uah_rate' => PriceConverter::rate(),
        ]);
    }

    protected function getFormSchema(): array
    {
        return [
            Forms\Components\Card::make()
                ->schema([
                    Forms\Components\TextInput::make('usd_uah_rate')
                        ->label('Курс USD → UAH')
                        ->helperText('Скільки гривень за 1 долар. Ціни товарів у базі — в USD; на сайті показуються в ₴.')
                        ->numeric()
                        ->required()
                        ->minValue(0.01)
                        ->step(0.01)
                        ->suffix('₴ / $1'),
                ]),
        ];
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $rate = (float) ($state['usd_uah_rate'] ?? 0);

        if ($rate <= 0) {
            Notification::make()
                ->danger()
                ->title('Некоректний курс')
                ->body('Курс має бути більше нуля.')
                ->send();

            return;
        }

        Setting::setValue(PriceConverter::RATE_KEY, round($rate, 4));

        Notification::make()
            ->success()
            ->title('Збережено')
            ->body('Курс оновлено. Ціни на вітрині перерахуються автоматично.')
            ->send();
    }
}
