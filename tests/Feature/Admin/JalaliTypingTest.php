<?php

namespace Tests\Feature\Admin;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\ViewErrorBag;
use Livewire\Component;
use Tests\TestCase;

class JalaliTypingTest extends TestCase
{
    public function test_a_jalali_date_can_be_typed(): void
    {
        $html = $this->render(DatePicker::make('starts_on')->jalali());

        $this->assertStringContainsString('saraJalaliTyping', $html);
        $this->assertStringContainsString('x-on:input="typed($event)"', $html);
        $this->assertDoesNotMatchRegularExpression('/\sreadonly/', $html);
    }

    public function test_a_read_only_date_cannot_be_typed(): void
    {
        $html = $this->render(DatePicker::make('starts_on')->jalali()->readOnly());

        $this->assertStringNotContainsString('x-on:input="typed($event)"', $html);
        $this->assertMatchesRegularExpression('/\sreadonly/', $html);
    }

    public function test_a_date_time_without_seconds_does_not_ask_for_them(): void
    {
        $html = $this->render(DateTimePicker::make('starts_at')->jalali()->seconds(false));

        $this->assertStringContainsString("'YYYY/MM/DD HH:mm'", $html);
    }

    private function render(DateTimePicker $picker): string
    {
        view()->share('errors', new ViewErrorBag);

        $livewire = new class extends Component implements HasSchemas
        {
            use InteractsWithSchemas;

            /** @var array<string, mixed> */
            public array $data = [];
        };

        return Schema::make($livewire)->statePath('data')->components([$picker])->toHtml();
    }
}
