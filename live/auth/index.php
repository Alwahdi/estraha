<?php
session_start();
$_SESSION["status_manager"]="out";
// session_unset();
header("location:login.php");