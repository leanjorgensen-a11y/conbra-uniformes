<?php
require __DIR__ . '/inc/bootstrap.php';
redirect(empty($_SESSION['IdUsuario']) ? 'login.php' : 'canjes.php');
