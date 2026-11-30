<?php
$host = 'localhost';
$dbname = 'ran_laundry';
$user = 'postgres';
$password = 'nana';

$conn = pg_connect("host=$host dbname=$dbname user=$user password=$password");
if (!$conn) {
die("Koneksi gagal: " . pg_last_error());
}

 pg_query($conn, "SET search_path TO public");
?>