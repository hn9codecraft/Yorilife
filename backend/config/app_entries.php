<?php

declare(strict_types=1);

/*
 * Yorilife Team app: when an employee may submit Sec. Qty and Closing Stock.
 *
 * There is no approval step. Submit writes straight to Bonus Calc, and the
 * employee may change and re-submit at any time.
 *
 * submit_deadline_enabled
 *   false (default, development mode): no deadline and no lock. Any month that
 *   is not in the future can be submitted and re-submitted.
 *   true: the open month can be submitted and re-submitted only through
 *   submit_deadline_day of the following month (India date, inclusive).
 *
 * submit_deadline_day
 *   Day of the following month (1-28). Used only when the switch is on.
 */

return [
    'submit_deadline_enabled' => false,
    'submit_deadline_day' => 3,
];
