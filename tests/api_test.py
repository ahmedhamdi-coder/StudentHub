"""StudentHub API tests (standard library only).

Start the PHP server first, then run:
    python tests/api_test.py                       # default http://127.0.0.1:8000/StudentHub/
    python tests/api_test.py http://127.0.0.1:8000/   # server root is the StudentHub folder
Every run creates its own random users, so it can be repeated on the same database.
"""
import http.cookiejar, json, sys, urllib.error, urllib.request, uuid

BASE = (sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8000/StudentHub/").rstrip("/") + "/"
API = BASE + "api/"
RUN = uuid.uuid4().hex[:8]
PASSWORD = "12345678"
results = []


class Client:
    def __init__(self):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        self.token = ""
        self.last_headers = {}

    def call(self, path, body=None):
        data, headers = None, {"Accept": "application/json"}
        if body is not None:
            payload = dict(body, csrf_token=self.token)
            data = json.dumps(payload).encode()
            headers.update({"Content-Type": "application/json", "X-CSRF-Token": self.token})
        request = urllib.request.Request(API + path, data=data, headers=headers)
        try:
            response = self.opener.open(request)
            status, text = response.status, response.read().decode()
        except urllib.error.HTTPError as error:
            response, status, text = error, error.code, error.read().decode()
        self.last_headers = dict(response.headers.items())
        try:
            parsed = json.loads(text)
        except ValueError:
            parsed = {"raw": text[:200]}
        if parsed.get("csrf_token"):
            self.token = parsed["csrf_token"]
        return status, parsed


def check(name, condition, detail=""):
    results.append(bool(condition))
    print(("PASS " if condition else "FAIL ") + name + ("" if condition else f"  -> {detail}"))


def register(client, label):
    client.call("auth.php?action=session")
    return client.call("auth.php?action=register", {"name": label, "email": f"{label.lower()}-{RUN}@test.com", "password": PASSWORD, "password_confirmation": PASSWORD})


# ---------- authentication ----------
a = Client()
status, body = a.call("auth.php?action=session")
check("session starts unauthenticated", status == 200 and body["authenticated"] is False)
check("security headers present", a.last_headers.get("X-Content-Type-Options") == "nosniff" and a.last_headers.get("X-Frame-Options") == "DENY" and "default-src 'self'" in a.last_headers.get("Content-Security-Policy", ""), a.last_headers)
status, body = register(a, "Ahmed")
check("register", status == 200 and body["success"], body)
email = f"ahmed-{RUN}@test.com"
check("duplicate email -> 409", a.call("auth.php?action=register", {"name": "A", "email": email, "password": PASSWORD, "password_confirmation": PASSWORD})[0] == 409)
check("invalid email -> 422", a.call("auth.php?action=register", {"name": "A", "email": "bad", "password": PASSWORD, "password_confirmation": PASSWORD})[0] == 422)
check("short password -> 422", a.call("auth.php?action=register", {"name": "A", "email": f"s-{RUN}@t.com", "password": "123", "password_confirmation": "123"})[0] == 422)
check("logout", a.call("auth.php?action=logout", {})[0] == 200)
check("protected endpoint after logout -> 401", a.call("tasks.php")[0] == 401)
a.call("auth.php?action=session")
check("wrong password -> 401", a.call("auth.php?action=login", {"email": email, "password": "wrongpass"})[0] == 401)
check("login", a.call("auth.php?action=login", {"email": email, "password": PASSWORD})[0] == 200)
check("session authenticated", a.call("auth.php?action=session")[1].get("authenticated") is True)

good_token = a.token
a.token = "bad"
check("bad CSRF token -> 403", a.call("tasks.php?method=create", {"title": "x", "priority": "Low"})[0] == 403)
a.token = good_token

# ---------- login throttling ----------
victim = Client()
register(victim, "Victim")
victim.call("auth.php?action=logout", {})
victim.call("auth.php?action=session")
victim_email = f"victim-{RUN}@test.com"
codes = [victim.call("auth.php?action=login", {"email": victim_email, "password": "wrong-password"})[0] for _ in range(5)]
check("first 4 wrong passwords -> 401, 5th locks -> 429", codes == [401, 401, 401, 401, 429], codes)
status, body = victim.call("auth.php?action=login", {"email": victim_email, "password": PASSWORD})
check("correct password is refused while locked -> 429", status == 429 and body.get("retry_after", 0) > 0, (status, body))
check("lock sends Retry-After header", "Retry-After" in victim.last_headers, victim.last_headers)

# ---------- tasks ----------
status, body = a.call("tasks.php?method=create", {"title": "Task1", "dueDate": "2099-01-01", "priority": "High", "category": "Study"})
check("task create", status == 200, body)
task_id = body.get("id")
check("task empty title -> 422", a.call("tasks.php?method=create", {"title": "", "priority": "High"})[0] == 422)
check("task bad priority -> 422", a.call("tasks.php?method=create", {"title": "T", "priority": "Bad"})[0] == 422)
check("task create bad date -> 422", a.call("tasks.php?method=create", {"title": "T", "priority": "Low", "dueDate": "garbage"})[0] == 422)
check("task update bad date -> 422", a.call("tasks.php?method=update", {"id": task_id, "title": "T", "dueDate": "garbage", "priority": "Low"})[0] == 422)
check("task update", a.call("tasks.php?method=update", {"id": task_id, "title": "Task1 edited", "dueDate": "2099-02-02", "priority": "Low", "category": "Lab"})[0] == 200)
check("task toggle", a.call("tasks.php?method=toggle", {"id": task_id})[0] == 200)
tasks = a.call("tasks.php?filter=completed")[1]["tasks"]
check("filter completed", len(tasks) == 1 and tasks[0]["completed"] is True and tasks[0]["title"] == "Task1 edited", tasks)
check("filter pending is empty", a.call("tasks.php?filter=pending")[1]["tasks"] == [])
check("task delete", a.call("tasks.php?method=delete", {"id": task_id})[0] == 200)
check("task delete again -> 404", a.call("tasks.php?method=delete", {"id": task_id})[0] == 404)
a.call("tasks.php?method=create", {"title": "Keep", "dueDate": "2099-01-05", "priority": "Medium", "category": "General"})

# ---------- courses ----------
status, body = a.call("courses.php?method=create", {"name": "Math", "code": "MA101", "credits": 3, "instructor": "Dr X", "progress": 40, "color": "#112233"})
check("course create", status == 200, body)
course_id = body.get("id")
check("course credits > 30 -> 422", a.call("courses.php?method=create", {"name": "Bad", "code": "B", "credits": 99, "progress": 0})[0] == 422)
check("course update", a.call("courses.php?method=update", {"id": course_id, "name": "Math2", "code": "MA101", "credits": 4, "instructor": "Dr Y", "progress": 60, "color": "zzz"})[0] == 200)
courses = a.call("courses.php")[1]["courses"]
check("course list (invalid color falls back)", len(courses) == 1 and courses[0]["color"] == "#3158d4" and courses[0]["progress"] == 60, courses)
check("course delete", a.call("courses.php?method=delete", {"id": course_id})[0] == 200)

# ---------- schedule ----------
status, body = a.call("schedule.php?method=create", {"course": "Math", "day": "Monday", "location": "H1", "startTime": "09:00", "endTime": "10:30"})
check("schedule create", status == 200, body)
class_id = body.get("id")
check("schedule end before start -> 422", a.call("schedule.php?method=create", {"course": "Math", "day": "Monday", "startTime": "11:00", "endTime": "10:00"})[0] == 422)
check("schedule bad day -> 422", a.call("schedule.php?method=create", {"course": "Math", "day": "Funday", "startTime": "09:00", "endTime": "10:00"})[0] == 422)
check("schedule update", a.call("schedule.php?method=update", {"id": class_id, "course": "Math", "day": "Tuesday", "location": "H2", "startTime": "09:00", "endTime": "11:00"})[0] == 200)
entry = a.call("schedule.php")[1]["schedule"][0]
check("schedule list", entry["day"] == "Tuesday" and entry["startTime"] == "09:00", entry)
check("schedule delete", a.call("schedule.php?method=delete", {"id": class_id})[0] == 200)
a.call("schedule.php?method=create", {"course": "Phys", "day": "Sunday", "location": "", "startTime": "08:00", "endTime": "09:00"})

# ---------- exams ----------
status, body = a.call("exams.php?method=create", {"title": "Final", "course": "Math", "date": "2099-05-01", "time": "10:00"})
check("exam create", status == 200, body)
exam_id = body.get("id")
check("exam create without time", a.call("exams.php?method=create", {"title": "NoTime", "course": "", "date": "2099-05-02", "time": ""})[0] == 200)
check("exam bad date -> 422", a.call("exams.php?method=create", {"title": "BadDate", "date": "01/02/2099"})[0] == 422)
check("exam update", a.call("exams.php?method=update", {"id": exam_id, "title": "Final2", "course": "Math", "date": "2099-05-03", "time": "11:00"})[0] == 200)
check("exam list", len(a.call("exams.php")[1]["exams"]) == 2)
check("exam delete", a.call("exams.php?method=delete", {"id": exam_id})[0] == 200)

# ---------- settings and dashboard ----------
settings = a.call("settings.php")[1]["settings"]
check("settings default", settings["studentName"] == "Ahmed" and settings["theme"] == "light", settings)
check("settings save", a.call("settings.php", {"studentName": "Ahmed M", "theme": "dark"})[0] == 200)
check("settings persisted", a.call("settings.php")[1]["settings"]["theme"] == "dark")
check("settings bad theme -> 422", a.call("settings.php", {"studentName": "x", "theme": "pink"})[0] == 422)
stats = a.call("dashboard.php")[1]["stats"]
check("dashboard stats", stats["tasks"] == 1 and stats["classes"] == 1 and stats["exams"] == 1, stats)

# ---------- data isolation ----------
b = Client()
register(b, "Other")
check("new user sees no tasks", b.call("tasks.php")[1]["tasks"] == [])
check("cannot delete another user's task -> 404", b.call("tasks.php?method=delete", {"id": 2})[0] == 404)

print(f"\n{sum(results)}/{len(results)} passed")
sys.exit(0 if all(results) else 1)
