<?php

declare(strict_types=1);

namespace TroopTracker\Plugins\OutsideTroops\Http\Requests;

use App\Models\Costume;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use TroopTracker\Plugins\OutsideTroops\Support\OutsideTroops;

/**
 * The Outside Troop form: who ran the troop, what and where it was, when, about how long,
 * the costume, and the details that prove the trooper was there.
 *
 * This garrison's own troops are only taken from before it used the tracker; later ones
 * are in the tracker already.
 */
class RequestOutsideTroopCreditRequest extends FormRequest
{
    public const RAN_BY_GARRISON = 'garrison';

    public const RAN_BY_OTHER = 'other';

    public const MAX_HOURS = 12;

    public function authorize(): bool
    {
        return $this->outsideTroops()->hostOrganization() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ran_by = [self::RAN_BY_OTHER];

        if ($this->outsideTroops()->trackerStartDate() !== null)
        {
            $ran_by[] = self::RAN_BY_GARRISON;
        }

        $costume_ids = self::costumeOptionsFor((int) $this->user()->id);

        return [
            'ran_by' => ['required', Rule::in($ran_by)],
            'hosted_by' => ['nullable', 'required_if:ran_by,'.self::RAN_BY_OTHER, 'string', 'max:80'],
            'name' => ['required', 'string', 'max:120'],
            'troop_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:'.OutsideTroops::EARLIEST_DATE,
                'before_or_equal:today',
                $this->beforeTheTracker(...),
            ],
            'hours' => ['required', 'integer', 'min:1', 'max:'.self::MAX_HOURS],
            'venue' => ['required', 'string', 'max:120'],
            'costume_id' => [
                $costume_ids === [] ? 'nullable' : 'required',
                'integer',
                Rule::in(array_keys($costume_ids)),
            ],
            'details' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'hosted_by' => __('outside-troops::plugin.garrison or group'),
            'name' => __('outside-troops::plugin.event name'),
            'troop_date' => __('outside-troops::plugin.date'),
            'venue' => __('outside-troops::plugin.place'),
            'costume_id' => __('outside-troops::plugin.costume'),
        ];
    }

    public function isOtherGarrison(): bool
    {
        return $this->validated('ran_by') === self::RAN_BY_OTHER;
    }

    /**
     * The costumes a trooper can pick, by id.
     *
     * @return array<int, string>
     */
    public static function costumeOptionsFor(int $trooper_id): array
    {
        return Costume::forTrooper($trooper_id)
            ->whereNotIn(Costume::NAME, [Costume::COMMAND_STAFF])
            ->orderBy(Costume::NAME)
            ->pluck(Costume::NAME, Costume::ID)
            ->all();
    }

    private function beforeTheTracker(string $attribute, mixed $value, Closure $fail): void
    {
        $start = $this->outsideTroops()->trackerStartDate();

        if ($this->input('ran_by') !== self::RAN_BY_GARRISON || $start === null || !is_string($value))
        {
            return;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, config('app.timezone'));

        if ($date !== false && $date->greaterThanOrEqualTo($start))
        {
            $fail(__('outside-troops::plugin.Troops from :date on are in the tracker already. Go back and search for it by its name.', [
                'date' => $start->localFormat('M j, Y'),
            ]));
        }
    }

    private function outsideTroops(): OutsideTroops
    {
        return app(OutsideTroops::class);
    }
}
