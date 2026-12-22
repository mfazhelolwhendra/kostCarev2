# Quick API Reference - KostCare Cleaner Module

## 🔐 Authentication

### Login (Get Token)
```http
POST /api/auth/login
Content-Type: application/json

{
  "email": "cleaner@example.com",
  "password": "password"
}
```

**Response**: Copy `data.token` untuk request berikutnya

---

## 📋 Endpoints (Requires Bearer Token)

Add header untuk semua endpoint protected:
```
Authorization: Bearer {your_token}
```

### 1️⃣ Get Jobs
```http
GET /api/cleaner/jobs
```
Returns: Available orders (verified, unassigned) + My assignments

### 2️⃣ Accept Job
```http
POST /api/cleaner/jobs/{order_id}/accept
```
Creates assignment, status: `diterima`

### 3️⃣ Update Status: Start Working
```http
PATCH /api/cleaner/jobs/{assignment_id}/status
Content-Type: multipart/form-data

status=sedang_dikerjakan
photo_before=(file)
description=Mulai membersihkan kamar
```
Order status changes to `in_progress`

### 4️⃣ Update Status: Complete
```http
PATCH /api/cleaner/jobs/{assignment_id}/status
Content-Type: multipart/form-data

status=selesai
photo_after=(file)
description=Pekerjaan selesai
```
Order status changes to `completed`

### 5️⃣ Logout
```http
POST /api/cleaner/logout
```
Revokes current token

---

## 🎯 Status Workflow

```
Order: verified → in_progress → completed
Assignment: diterima → sedang_dikerjakan → selesai
```

**Rules**:
- `diterima` → `sedang_dikerjakan`: requires `photo_before`
- `sedang_dikerjakan` → `selesai`: requires `photo_after`
- Cannot skip status (e.g., `diterima` → `selesai` = ❌)

---

## ⚡ Quick Test (cURL)

### 1. Login
```bash
curl -X POST http://localhost:8000/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"cleaner@example.com","password":"password"}'
```

### 2. Get Jobs (use token from step 1)
```bash
curl -X GET http://localhost:8000/api/cleaner/jobs \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

### 3. Accept Job
```bash
curl -X POST http://localhost:8000/api/cleaner/jobs/1/accept \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

### 4. Start Working
```bash
curl -X PATCH http://localhost:8000/api/cleaner/jobs/1/status \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -F "status=sedang_dikerjakan" \
  -F "photo_before=@/path/to/image.jpg" \
  -F "description=Mulai membersihkan"
```

### 5. Complete Job
```bash
curl -X PATCH http://localhost:8000/api/cleaner/jobs/1/status \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -F "status=selesai" \
  -F "photo_after=@/path/to/image.jpg" \
  -F "description=Selesai dengan baik"
```

---

## 🔥 HTTP Status Codes

| Code | Meaning |
|------|---------|
| 200 | Success |
| 201 | Created (job accepted) |
| 401 | Unauthorized (invalid token) |
| 403 | Forbidden (not your assignment) |
| 404 | Not Found |
| 409 | Conflict (job already taken) |
| 422 | Validation Error |

---

## 📝 Notes

- Token expires: 24 hours
- Max file size: 5MB
- Allowed formats: jpeg, jpg, png, gif
- Only cleaners can access API
- Cleaner can only access their own assignments

---

**Full Documentation**: See `docs/API_DOCUMENTATION.md`  
**Implementation Details**: See `IMPLEMENTASI_REST_API.md`
