# Pengguna, peran dan permission

> Dibuat oleh `php artisan docs:api`. Jangan diedit manual.

Pengguna tenant, peran dan daftar permission.

| Method | Path | Ringkasan | Akses |
|---|---|---|---|
| GET | `/dashboard/permissions` | Daftar Permissions | login tenant (sesi) · permission `permissions-access` |
| POST | `/dashboard/roles` | Simpan Roles baru | login tenant (sesi) · permission `roles-create` · konfirmasi password terbaru |
| GET | `/dashboard/roles` | Daftar Roles | login tenant (sesi) · permission `roles-access` |
| PUT/PATCH | `/dashboard/roles/{role}` | Ubah Roles | login tenant (sesi) · permission `roles-update` · konfirmasi password terbaru |
| DELETE | `/dashboard/roles/{role}` | Hapus Roles | login tenant (sesi) · permission `roles-delete` · konfirmasi password terbaru |
| POST | `/dashboard/users` | Simpan Users baru | login tenant (sesi) · permission `users-create` · konfirmasi password terbaru |
| GET | `/dashboard/users` | Daftar Users | login tenant (sesi) · permission `users-access` |
| GET | `/dashboard/users/create` | Form tambah Users | login tenant (sesi) · permission `users-create` |
| PUT/PATCH | `/dashboard/users/{user}` | Ubah Users | login tenant (sesi) · permission `users-update` · konfirmasi password terbaru |
| DELETE | `/dashboard/users/{user}` | Remove one user, or a comma separated list of them | login tenant (sesi) · permission `users-delete` · konfirmasi password terbaru |
| GET | `/dashboard/users/{user}/edit` | Form ubah Users | login tenant (sesi) · permission `users-update` |

## GET /dashboard/permissions

Daftar Permissions

- **URL:** `{tenant_url}/dashboard/permissions`
- **Route:** `permissions.index` · `PermissionController@index`
- **Akses:** login tenant (sesi) · permission `permissions-access` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## POST /dashboard/roles

Simpan Roles baru

- **URL:** `{tenant_url}/dashboard/roles`
- **Route:** `roles.store` · `RoleController@store`
- **Akses:** login tenant (sesi) · permission `roles-create` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `RoleRequest`

`selectedPermission` berisi id atau nama permission (dashboard mengirim id); array kosong berarti tanpa permission. Butuh `POST /confirm-password` lebih dulu.

| Field | Aturan |
|---|---|
| `"{$this->field}.*"` | required, (closure) |
| `$this->field` | present, array |
| `name` | required, string, max:255, Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($roleId) |

Contoh body (JSON):

```json
{
    "name": "Contoh Peran",
    "selectedPermission": [
        "dashboard-access"
    ]
}
```

## GET /dashboard/roles

Daftar Roles

- **URL:** `{tenant_url}/dashboard/roles`
- **Route:** `roles.index` · `RoleController@index`
- **Akses:** login tenant (sesi) · permission `roles-access` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PUT|PATCH /dashboard/roles/{role}

Ubah Roles

- **URL:** `{tenant_url}/dashboard/roles/{role}`
- **Route:** `roles.update` · `RoleController@update`
- **Akses:** login tenant (sesi) · permission `roles-update` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `role`
- **Validasi:** `RoleRequest`

Sama seperti `POST /dashboard/roles`. Peran `super-admin` tidak bisa diubah (403).

| Field | Aturan |
|---|---|
| `"{$this->field}.*"` | required, (closure) |
| `$this->field` | present, array |
| `name` | required, string, max:255, Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($roleId) |

Contoh body (JSON):

```json
{
    "name": "Contoh Peran",
    "selectedPermission": [
        "dashboard-access"
    ]
}
```

## DELETE /dashboard/roles/{role}

Hapus Roles

- **URL:** `{tenant_url}/dashboard/roles/{role}`
- **Route:** `roles.destroy` · `RoleController@destroy`
- **Akses:** login tenant (sesi) · permission `roles-delete` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `role`

Peran `super-admin` tidak bisa dihapus (403). Butuh `POST /confirm-password` lebih dulu.

## POST /dashboard/users

Simpan Users baru

- **URL:** `{tenant_url}/dashboard/users`
- **Route:** `users.store` · `UserController@store`
- **Akses:** login tenant (sesi) · permission `users-create` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Validasi:** `UserRequest`

| Field | Aturan |
|---|---|
| `"{$this->field}.*"` | string, Rule::exists('roles', 'name')->where('guard_name', 'web') |
| `$this->field` | required, array, min:1 |
| `avatar` | nullable, image, max:2048 |
| `email` | required, email, max:255, Rule::unique('users', 'email')->ignore($userId) |
| `name` | required, string, max:255 |
| `password` | $isCreate ? 'required' : 'nullable', string, min:8, confirmed |

Contoh body (JSON):

```json
{
    "avatar": null,
    "email": "user@example.test",
    "name": "Contoh Name",
    "password": "Password123!",
    "password_confirmation": "Password123!"
}
```

## GET /dashboard/users

Daftar Users

- **URL:** `{tenant_url}/dashboard/users`
- **Route:** `users.index` · `UserController@index`
- **Akses:** login tenant (sesi) · permission `users-access` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## GET /dashboard/users/create

Form tambah Users

- **URL:** `{tenant_url}/dashboard/users/create`
- **Route:** `users.create` · `UserController@create`
- **Akses:** login tenant (sesi) · permission `users-create` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`

## PUT|PATCH /dashboard/users/{user}

Ubah Users

- **URL:** `{tenant_url}/dashboard/users/{user}`
- **Route:** `users.update` · `UserController@update`
- **Akses:** login tenant (sesi) · permission `users-update` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `user`
- **Validasi:** `UserRequest`

| Field | Aturan |
|---|---|
| `"{$this->field}.*"` | string, Rule::exists('roles', 'name')->where('guard_name', 'web') |
| `$this->field` | required, array, min:1 |
| `avatar` | nullable, image, max:2048 |
| `email` | required, email, max:255, Rule::unique('users', 'email')->ignore($userId) |
| `name` | required, string, max:255 |
| `password` | $isCreate ? 'required' : 'nullable', string, min:8, confirmed |

Contoh body (JSON):

```json
{
    "avatar": null,
    "email": "user@example.test",
    "name": "Contoh Name",
    "password": "Password123!",
    "password_confirmation": "Password123!"
}
```

## DELETE /dashboard/users/{user}

Remove one user, or a comma separated list of them

- **URL:** `{tenant_url}/dashboard/users/{user}`
- **Route:** `users.destroy` · `UserController@destroy`
- **Akses:** login tenant (sesi) · permission `users-delete` · email terverifikasi · langganan aktif · konfirmasi password terbaru
- **Respon:** redirect 302 (pesan di flash session); error validasi 422 JSON bila `Accept: application/json`
- **Parameter path:** `user`

## GET /dashboard/users/{user}/edit

Form ubah Users

- **URL:** `{tenant_url}/dashboard/users/{user}/edit`
- **Route:** `users.edit` · `UserController@edit`
- **Akses:** login tenant (sesi) · permission `users-update` · email terverifikasi · langganan aktif
- **Respon:** halaman Inertia: kirim header `X-Inertia` untuk menerima JSON `{component, props, url, version}`
- **Parameter path:** `user`
