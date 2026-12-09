<?php
$appTitle = "PHP Dashboard";
$user = "Alex";
$serverDate = date("M d, Y");
$tasks = 4;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo $appTitle; ?></title>
  <link rel="stylesheet" href="style.css" />
</head>
<body>
  <header class="top">
    <div>
      <h1><?php echo $appTitle; ?></h1>
      <p>Welcome back, <?php echo $user; ?> &bull; <?php echo $serverDate; ?></p>
    </div>
    <span class="pill">PHP 8.x</span>
  </header>
  <section class="grid">
    <div class="stat"><span>Active Tasks</span><strong><?php echo $tasks; ?></strong></div>
    <div class="stat"><span>Status</span><strong class="ok">Online</strong></div>
  </section>
  <section class="card">
    <h3>Quick Action</h3>
    <div class="row">
      <input id="itemInput" type="text" placeholder="Add new record..." />
      <button onclick="addRecord()">Save</button>
    </div>
    <ul id="recordList">
      <li>Sync MySQL inventory</li>
      <li>Export daily invoice PDF</li>
    </ul>
  </section>
  <script src="app.js"></script>
</body>
</html>