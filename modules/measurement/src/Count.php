<?php

namespace Narvi\Measurement;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * How many times something happened on a page in a day, as one tool counted it. Only Results writes them.
 *
 * Each day that was read has a row for "page_view" with the empty path, also when it is 0: so a day without visits is not a day that nobody read.
 *
 * @property string $tool the name of the integration
 * @property string $day as YYYY-MM-DD, by the days of the tool
 * @property string $path as App\Models\Redirect::form() gives it, empty when the tool did not say on which page
 * @property string $event in schemas/events.json
 * @property int $count
 */
#[Table('measurement_counts', incrementing: false, timestamps: false)]
class Count extends Model {}
