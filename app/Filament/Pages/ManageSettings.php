<?php

namespace App\Filament\Pages;

use App\Enums\ShiftSession;
use App\Models\EggDistribution;
use App\Models\FeedPurchase;
use App\Models\Setting;
use BackedEnum;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ManageSettings extends Page implements HasSchemas
{
    use InteractsWithSchemas;

    protected string $view = 'filament.pages.manage-settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Admin';

    protected static ?string $navigationLabel = 'Settings';

    protected static ?string $title = 'Settings';

    protected static ?int $navigationSort = 30;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public function mount(): void
    {
        $data = [
            'generate_day' => (int) Setting::get('schedule.generate_day', 25),
            'feed_warn_days' => FeedPurchase::warnDays(),
            'egg_default_quantity' => EggDistribution::defaultQuantity(),
        ];

        foreach (ShiftSession::cases() as $session) {
            [$start, $end] = $session->defaultTimes();
            $times = Setting::get("shift.{$session->value}", ['start' => $start, 'end' => $end]);
            $data["{$session->value}_start"] = substr($times['start'], 0, 5);
            $data["{$session->value}_end"] = substr($times['end'], 0, 5);
            $data["{$session->value}_reminder"] = substr(Setting::get("reminder.{$session->value}", $session->defaultReminderTime()), 0, 5);
        }

        $this->form->fill($data);
    }

    public function form(Schema $schema): Schema
    {
        $sections = collect(ShiftSession::cases())->map(fn (ShiftSession $session) => Section::make($session->getLabel().' shift')
            ->description($session === ShiftSession::Morning
                ? 'Members are reminded the evening before.'
                : 'Members are reminded on the day of the shift.')
            ->schema([
                TimePicker::make("{$session->value}_start")->label('Starts')->seconds(false)->required(),
                TimePicker::make("{$session->value}_end")->label('Ends')->seconds(false)->required()->after("{$session->value}_start"),
                TimePicker::make("{$session->value}_reminder")->label('Reminder email at')->seconds(false)->required(),
            ])
            ->columns(3))->all();

        return $schema
            ->components([
                ...$sections,
                Section::make('Monthly schedule')
                    ->schema([
                        TextInput::make('generate_day')
                            ->label('Generate next month\'s draft on day')
                            ->helperText('Day of the month (1–28). New times apply to newly generated schedules; existing shifts keep theirs.')
                            ->numeric()->integer()->minValue(1)->maxValue(28)->required(),
                    ]),
                Section::make('Eggs')
                    ->schema([
                        TextInput::make('egg_default_quantity')
                            ->label('Eggs pre-filled for each family')
                            ->helperText('The number suggested when distributing eggs to a family. The admin can still change it each time.')
                            ->numeric()->integer()->minValue(1)->maxValue(100)->required(),
                    ]),
                Section::make('Chicken feed')
                    ->schema([
                        TextInput::make('feed_warn_days')
                            ->label('Warn the admins when the feed runs out within (days)')
                            ->helperText('They get a notification once per lot, and a banner on the dashboard.')
                            ->numeric()->integer()->minValue(1)->maxValue(60)->required(),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        foreach (ShiftSession::cases() as $session) {
            Setting::put("shift.{$session->value}", [
                'start' => $data["{$session->value}_start"],
                'end' => $data["{$session->value}_end"],
            ]);
            Setting::put("reminder.{$session->value}", $data["{$session->value}_reminder"]);
        }
        Setting::put('schedule.generate_day', (int) $data['generate_day']);
        Setting::put('feed.warn_days', (int) $data['feed_warn_days']);
        Setting::put('eggs.default_quantity', (int) $data['egg_default_quantity']);

        Notification::make()->title('Settings saved')->success()->send();
    }
}
