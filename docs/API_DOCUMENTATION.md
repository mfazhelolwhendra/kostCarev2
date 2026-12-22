# KostCare REST API Documentation - Cleaner Module

## Base URL
```
http://localhost/api
```

## Authentication
All protected endpoints require Bearer token authentication via Laravel Sanctum.

Add header:
```
Authorization: Bearer {your_token_here}
```

---

## Endpoints

### 1. POST /api/auth/login
**Login and get access token (Cleaner only)**

#### Request Body
```json
{
  "email": "cleaner@example.com",
  "password": "password"
}
```

#### Success Response (200 OK)
```json
{
  "message": "Login berhasil.",
  "data": {
    "token": "1|abcdef123456...",
    "token_type": "Bearer",
    "expires_at": "2024-12-23T15:00:00.000000Z",
    "user": {
      "id": 1,
      "name": "Cleaner Name",
      "email": "cleaner@example.com",
      "role": "cleaner",
      "phone": "08123456789"
    }
  }
}
```

#### Error Responses
- **401 Unauthorized**: Email atau password salah
- **403 Forbidden**: API hanya tersedia untuk Cleaner (non-cleaner role)

---

### 2. GET /api/cleaner/jobs
**Get available jobs and my assignments** (Protected)

Requires: `Authorization: Bearer {token}`

#### Query Parameters
- `available_page` (optional): Page number for available orders (default: 1)
- `jobs_page` (optional): Page number for my assignments (default: 1)

#### Success Response (200 OK)
```json
{
  "message": "Data berhasil diambil.",
  "data": {
    "available_orders": {
      "data": [
        {
          "id": 1,
          "user_id": 2,
          "service_id": 1,
          "total_price": "50000.00",
          "order_date": "2024-12-23",
          "order_time": "10:00",
          "address": "Jl. Contoh No. 123",
          "notes": null,
          "status": "verified",
          "created_at": "2024-12-22T12:00:00.000000Z",
          "updated_at": "2024-12-22T12:00:00.000000Z",
          "service": {
            "id": 1,
            "name": "Pembersihan Kamar",
            "price": "50000.00"
          },
          "user": {
            "id": 2,
            "name": "Student Name",
            "email": "student@example.com"
          }
        }
      ],
      "current_page": 1,
      "last_page": 1,
      "per_page": 10,
      "total": 1
    },
    "my_assignments": {
      "data": [
        {
          "id": 1,
          "order_id": 2,
          "cleaner_id": 1,
          "accepted_at": "2024-12-22T10:00:00.000000Z",
          "started_at": null,
          "completed_at": null,
          "status": "diterima",
          "created_at": "2024-12-22T10:00:00.000000Z",
          "updated_at": "2024-12-22T10:00:00.000000Z",
          "order": {
            "id": 2,
            "service_id": 1,
            "total_price": "50000.00",
            "status": "verified",
            "service": {
              "id": 1,
              "name": "Pembersihan Kamar"
            },
            "user": {
              "id": 2,
              "name": "Student Name"
            }
          }
        }
      ],
      "current_page": 1,
      "last_page": 1,
      "per_page": 10,
      "total": 1
    }
  }
}
```

#### Error Responses
- **401 Unauthorized**: Token tidak valid atau tidak ada

---

### 3. POST /api/cleaner/jobs/{order}/accept
**Accept an available job** (Protected)

Requires: `Authorization: Bearer {token}`

#### URL Parameters
- `{order}`: Order ID to accept

#### Success Response (201 Created)
```json
{
  "message": "Pekerjaan berhasil diterima.",
  "data": {
    "assignment": {
      "id": 1,
      "order_id": 1,
      "cleaner_id": 1,
      "accepted_at": "2024-12-22T15:00:00.000000Z",
      "started_at": null,
      "completed_at": null,
      "status": "diterima",
      "created_at": "2024-12-22T15:00:00.000000Z",
      "updated_at": "2024-12-22T15:00:00.000000Z",
      "order": {
        "id": 1,
        "total_price": "50000.00",
        "order_date": "2024-12-23",
        "service": {
          "name": "Pembersihan Kamar"
        }
      }
    }
  }
}
```

#### Error Responses
- **401 Unauthorized**: Token tidak valid
- **404 Not Found**: Order tidak ditemukan
- **409 Conflict**: Pekerjaan sudah diambil atau tidak tersedia

---

### 4. PATCH /api/cleaner/jobs/{assignment}/status
**Update job status** (Protected)

Requires: `Authorization: Bearer {token}`

#### URL Parameters
- `{assignment}`: Assignment ID

#### Request Body (Multipart Form Data)
For status `sedang_dikerjakan`:
```
status: "sedang_dikerjakan"
photo_before: (file, required if not uploaded before)
description: "Mulai membersihkan kamar" (optional)
```

For status `selesai`:
```
status: "selesai"
photo_after: (file, required)
description: "Pekerjaan selesai dengan baik" (optional)
```

#### Validation Rules
- `status`: required, must be `sedang_dikerjakan` or `selesai`
- `photo_before`: image, max 5MB, formats: jpeg, jpg, png, gif
- `photo_after`: image, max 5MB, formats: jpeg, jpg, png, gif
- `description`: string, max 2000 characters

#### Status Transition Rules
- `diterima` → `sedang_dikerjakan` (requires `photo_before`)
- `sedang_dikerjakan` → `selesai` (requires `photo_after`)
- Cannot skip statuses (e.g., `diterima` → `selesai` is invalid)

#### Success Response (200 OK)
```json
{
  "message": "Status pekerjaan berhasil diperbarui.",
  "data": {
    "assignment": {
      "id": 1,
      "order_id": 1,
      "cleaner_id": 1,
      "accepted_at": "2024-12-22T10:00:00.000000Z",
      "started_at": "2024-12-22T15:00:00.000000Z",
      "completed_at": null,
      "status": "sedang_dikerjakan",
      "created_at": "2024-12-22T10:00:00.000000Z",
      "updated_at": "2024-12-22T15:00:00.000000Z",
      "order": {
        "id": 1,
        "status": "in_progress",
        "service": {
          "name": "Pembersihan Kamar"
        }
      },
      "evidence": {
        "id": 1,
        "assignment_id": 1,
        "photo_before": "work-evidences/abc123.jpg",
        "photo_after": null,
        "description": "Mulai membersihkan kamar"
      }
    }
  }
}
```

#### Error Responses
- **401 Unauthorized**: Token tidak valid
- **403 Forbidden**: Tidak memiliki akses ke assignment ini (bukan milik cleaner)
- **404 Not Found**: Assignment tidak ditemukan
- **422 Unprocessable Entity**: 
  - Status transition tidak valid
  - `photo_before` required saat mulai pekerjaan
  - `photo_after` required saat selesai
  - Validation errors

---

### 5. POST /api/cleaner/logout
**Logout and revoke current token** (Protected)

Requires: `Authorization: Bearer {token}`

#### Success Response (200 OK)
```json
{
  "message": "Logout berhasil."
}
```

#### Error Responses
- **401 Unauthorized**: Token tidak valid

---

## Status Codes Summary

| Code | Meaning | Usage |
|------|---------|-------|
| 200 | OK | Successful GET/PATCH/POST request |
| 201 | Created | Resource created successfully (accept job) |
| 401 | Unauthorized | Missing or invalid token, wrong credentials |
| 403 | Forbidden | Valid token but not authorized (wrong role, not owner) |
| 404 | Not Found | Resource doesn't exist |
| 409 | Conflict | Resource conflict (double job acceptance) |
| 422 | Unprocessable Entity | Validation errors, invalid status transition |
| 500 | Internal Server Error | Server error |

---

## Testing with Postman

### 1. Login
```
POST http://localhost/api/auth/login
Body (JSON):
{
  "email": "cleaner@example.com",
  "password": "password"
}
```
Copy the `token` from response.

### 2. Set Authorization Header
In Postman, add header for all subsequent requests:
```
Authorization: Bearer {paste_token_here}
```

### 3. Get Jobs
```
GET http://localhost/api/cleaner/jobs
```

### 4. Accept Job
```
POST http://localhost/api/cleaner/jobs/1/accept
```
(Replace `1` with actual order ID from step 3)

### 5. Update Status to "sedang_dikerjakan"
```
PATCH http://localhost/api/cleaner/jobs/1/status
Body (form-data):
- status: sedang_dikerjakan
- photo_before: (upload image file)
- description: Mulai membersihkan kamar
```

### 6. Update Status to "selesai"
```
PATCH http://localhost/api/cleaner/jobs/1/status
Body (form-data):
- status: selesai
- photo_after: (upload image file)
- description: Pekerjaan selesai dengan baik
```

### 7. Logout
```
POST http://localhost/api/cleaner/logout
```

---

## Notes

- All timestamps use ISO 8601 format with timezone
- File uploads must use `multipart/form-data` content type
- Maximum file size: 5MB per image
- Token expires after 24 hours
- Only cleaners can access API endpoints (checked during login)
- Cleaner can only view/update their own assignments (enforced by AssignmentPolicy)
- Database transactions ensure job acceptance is atomic (prevents race conditions)
- All existing web routes remain unchanged and functional
