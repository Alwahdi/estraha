<?php
session_start();
if (!isset($_SESSION['logged_in'])) {

    if($_SESSION['logged_in']==true){

    }

    else{

        header("Location: auth/login.php");
        exit;

    }
   
}
