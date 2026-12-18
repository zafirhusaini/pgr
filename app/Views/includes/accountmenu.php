<div class="dropdown"><button aria-label="Account menu" class="btn dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-person-circle"></i> <span class="user-name"><?=esc(session('name'))?></span></button><div class="dropdown-menu dropdown-menu-end p-2"><?php if(session('role')==='admin'): ?><a class="dropdown-item" href="/management">Management</a><?php else: ?>
<a class="dropdown-item" href="/dashboard">My dashboard</a>
<a class="dropdown-item" href="/bookings">My bookings</a>
<a class="dropdown-item" href="/profile">My profile</a>
<a class="dropdown-item" href="/password">Change password</a>
<?php endif ?><form method="post" action="/logout"><?=csrf_field()?><button class="dropdown-item">Log out</button></form></div></div>
