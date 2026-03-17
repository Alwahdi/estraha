<?php
$cmd = 'timeout 5';
$descriptors = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];

// Test 1: Without bypass_shell
echo "Test 1: Default behavior\n";
$proc1 = proc_open($cmd, $descriptors, $pipes1);
$status1 = proc_get_status($proc1);
$pid1 = $status1['pid'];
echo "PID 1: $pid1\n";

// Check tasklist for this PID
$output1 = [];
exec("tasklist /FI \"PID eq $pid1\"", $output1);
echo implode("\n", $output1) . "\n";
proc_close($proc1);


// Test 2: With bypass_shell
echo "\nTest 2: bypass_shell = true\n";
$options = ['bypass_shell' => true];
$proc2 = proc_open($cmd, $descriptors, $pipes2, null, null, $options);
$status2 = proc_get_status($proc2);
$pid2 = $status2['pid'];
echo "PID 2: $pid2\n";

// Check tasklist for this PID
$output2 = [];
exec("tasklist /FI \"PID eq $pid2\"", $output2);
echo implode("\n", $output2) . "\n";
proc_close($proc2);
?>
