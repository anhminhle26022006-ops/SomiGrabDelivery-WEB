<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__ . '/../app/Services/PricingConfiguration.php';

$distance = ['min_km'=>0, 'max_km'=>null, 'amount_minor'=>0];
$time = ['starts_at_local'=>'00:00', 'ends_at_local'=>'23:59', 'day_of_week'=>0, 'multiplier'=>1];
$weather = ['provider_condition_code'=>'RAIN', 'multiplier'=>1.5];
$cancel = ['after_status'=>'PICKED_UP', 'fee_minor'=>0];
$score = ['deduction_points'=>1, 'lock_threshold'=>2, 'recovery_points'=>0];
$config = [
    'distance_bands'=>[$distance, ['max_km'=>5] + $distance],
    'time_bands'=>[$time, ['day_of_week'=>6] + $time, ['day_of_week'=>null] + $time],
    'weather_bands'=>array_fill(0, 100, $weather),
    'cancellation_rules'=>[$cancel], 'score_policy'=>$score,
    'return_fee_minor'=>0, 'failed_return_fixed_minor'=>10, 'successful_delivery_percentage'=>100,
];
$input = ['currency_code'=>'VND', 'configuration'=>$config];
if (PricingConfiguration::validate($input) !== $input) throw new RuntimeException('Pricing output changed');
$invalid = [
    ['distance_bands'=>[['min_km'=>0, 'amount_minor'=>0]]],
    ['distance_bands'=>[['max_km'=>0] + $distance]],
    ['distance_bands'=>[['amount_minor'=>-1] + $distance]],
    ['time_bands'=>[['day_of_week'=>7] + $time]],
    ['time_bands'=>[['day_of_week'=>-1] + $time]],
    ['time_bands'=>[['day_of_week'=>'1'] + $time]],
    ['time_bands'=>[['starts_at_local'=>'24:00'] + $time]],
    ['time_bands'=>[['ends_at_local'=>'00:00'] + $time]],
    ['weather_bands'=>array_fill(0, 101, $weather)],
    ['weather_bands'=>[['provider_condition_code'=>''] + $weather]],
    ['weather_bands'=>[false]],
    ['cancellation_rules'=>[['after_status'=>'UNKNOWN'] + $cancel]],
    ['cancellation_rules'=>[['fee_minor'=>-1] + $cancel]],
    ['score_policy'=>'invalid'],
    ['score_policy'=>['lock_threshold'=>-1] + $score],
    ['successful_delivery_percentage'=>101],
    ['unexpected'=>1], [],
];
foreach ($invalid as $i => $bad) {
    try {
        PricingConfiguration::validate(['currency_code'=>'USD', 'configuration'=>$bad]);
    } catch (ApiProblem $error) {
        if ($error->status !== 422 || $error->errorCode !== 'VALIDATION_ERROR') throw $error;
        continue;
    }
    throw new RuntimeException("Invalid pricing case $i accepted");
}

define('SOMI_FRONT_CONTROLLER', true);
$render = require __DIR__ . '/../app/Views/admin/_account_sidebar.php';
foreach (['users', 'customers', 'shippers'] as $active) {
    ob_start();
    $render($active);
    $html = ob_get_clean();
    $expected = 'view=' . $active . '" class="menu-item active"';
    if (substr_count($html, 'menu-item active') !== 1 || !str_contains($html, $expected)
        || !str_contains($html, 'data-signout') || !str_contains($html, 'view=backend')) {
        throw new RuntimeException("Incorrect menu for $active");
    }
}
echo "EXP05 pricing and account menus passed.\n";
