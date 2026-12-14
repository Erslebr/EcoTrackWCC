
import cv2
import requests
import time
import threading
from flask import Flask, Response, jsonify, request
from ultralytics import YOLO

# =====================================
# ECOTRACK CONFIGURATION
# =====================================

MODEL_NAME = "yolo11n.pt"
CAMERA_SOURCE = 0

API_URL = "http://localhost/ecotrack/api/vehicle_ingest.php"

VEHICLE_CLASSES = [2, 3, 5, 7]

CLASS_NAMES = {
    2: "car_suv",
    3: "motorcycle",
    5: "van_truck",
    7: "van_truck"
}

CONFIDENCE = 0.5

# Vertical counting line position
LINE_POSITION = 0.50

API_RETRY_DELAY = 3

STREAM_HOST = "127.0.0.1"
STREAM_PORT = 5000

# =====================================
# FLASK LIVE STREAM SERVER
# =====================================

app = Flask(__name__)

latest_frame = None
frame_lock = threading.Lock()
camera_online = False


# FIXED CORS CONFIGURATION
@app.after_request
def add_cors_headers(response):

    response.headers["Access-Control-Allow-Origin"] = "*"

    response.headers["Access-Control-Allow-Methods"] = (
        "GET, OPTIONS"
    )

    response.headers["Access-Control-Allow-Headers"] = (
        "Content-Type, X-Requested-With, Authorization"
    )

    response.headers["Access-Control-Max-Age"] = "86400"

    response.headers["Cache-Control"] = "no-cache"

    return response


def generate_frames():

    while True:

        with frame_lock:
            frame = latest_frame.copy() if latest_frame is not None else None

        if frame is None:
            time.sleep(0.1)
            continue

        success, buffer = cv2.imencode(
            ".jpg",
            frame,
            [cv2.IMWRITE_JPEG_QUALITY, 80]
        )

        if not success:
            continue

        yield (
            b"--frame\r\n"
            b"Content-Type: image/jpeg\r\n\r\n"
            + buffer.tobytes()
            + b"\r\n"
        )

        time.sleep(0.03)


@app.route("/video_feed", methods=["GET", "OPTIONS"])
def video_feed():

    if request.method == "OPTIONS":
        return "", 204

    return Response(
        generate_frames(),
        mimetype="multipart/x-mixed-replace; boundary=frame"
    )


# FIXED CAMERA STATUS ENDPOINT
@app.route("/camera_status", methods=["GET", "OPTIONS"])
def camera_status():

    if request.method == "OPTIONS":
        return "", 204

    return jsonify({
        "online": camera_online
    })


def start_stream_server():

    app.run(
        host=STREAM_HOST,
        port=STREAM_PORT,
        threaded=True,
        use_reloader=False
    )


# =====================================
# DATABASE COMMUNICATION
# =====================================

def send_vehicle_record(vehicle_type, direction):

    payload = {
        "vehicle_type": vehicle_type,
        "direction": direction,
        "vehicle_count": 1
    }

    try:

        response = requests.post(
            API_URL,
            json=payload,
            timeout=5
        )

        if response.ok:

            print(
                f"DATABASE SUCCESS: "
                f"{vehicle_type} | {direction}"
            )

            return True

        print(
            f"API ERROR: HTTP {response.status_code} "
            f"| {response.text[:200]}"
        )

    except requests.RequestException as error:

        print(f"CONNECTION ERROR: {error}")

    return False


# =====================================
# RETRY FAILED API REQUESTS
# =====================================

pending_records = []


def process_pending_records():

    for record in pending_records[:]:

        if time.time() - record["last_attempt"] < API_RETRY_DELAY:
            continue

        record["last_attempt"] = time.time()

        success = send_vehicle_record(
            record["vehicle_type"],
            record["direction"]
        )

        if success:
            pending_records.remove(record)


# =====================================
# INITIALIZATION
# =====================================

print("Loading EcoTrack YOLO model...")

model = YOLO(MODEL_NAME)

# Start Flask streaming server
stream_thread = threading.Thread(
    target=start_stream_server,
    daemon=True
)

stream_thread.start()

print("Live stream server starting...")
print(f"Video: http://localhost:{STREAM_PORT}/video_feed")
print(f"Status: http://localhost:{STREAM_PORT}/camera_status")

time.sleep(1)

# Open laptop webcam
cap = cv2.VideoCapture(CAMERA_SOURCE)

vehicles = {}
counted_ids = set()

incoming_total = 0
outgoing_total = 0

LINE_X = None
width = None
height = None

print("EcoTrack Vehicle Monitoring Started")
print("Counting direction: LEFT = OUT | RIGHT = IN")
print("Press Q to stop.")


# =====================================
# CAMERA PROCESSING
# =====================================

try:

    while True:

        # Reconnect camera if disconnected
        if not cap.isOpened():
            cap.open(CAMERA_SOURCE)

        ret, frame = cap.read()

        if not ret:

            camera_online = False

            with frame_lock:
                latest_frame = None

            print("WARNING: Camera unavailable. Reconnecting...")

            cap.release()
            time.sleep(3)

            process_pending_records()
            continue

        camera_online = True

        height, width = frame.shape[:2]

        # Initialize vertical counting line
        if LINE_X is None:

            LINE_X = int(width * LINE_POSITION)

            print(f"Camera resolution: {width}x{height}")
            print(f"Vertical counting line: X={LINE_X}")

        # =================================
        # YOLO DETECTION AND TRACKING
        # =================================

        results = model.track(
            frame,
            persist=True,
            tracker="bytetrack.yaml",
            classes=VEHICLE_CLASSES,
            conf=CONFIDENCE,
            verbose=False
        )

        result = results[0]

        if result.boxes is not None and result.boxes.id is not None:

            boxes = result.boxes

            tracking_ids = boxes.id.int().cpu().tolist()
            class_ids = boxes.cls.int().cpu().tolist()
            coordinates = boxes.xyxy.cpu().tolist()

            for track_id, class_id, coords in zip(
                tracking_ids,
                class_ids,
                coordinates
            ):

                vehicle_type = CLASS_NAMES.get(class_id)

                if vehicle_type is None:
                    continue

                x1, y1, x2, y2 = coords

                center_x = int((x1 + x2) / 2)

                if track_id not in vehicles:

                    vehicles[track_id] = {
                        "vehicle_type": vehicle_type,
                        "previous_x": center_x,
                        "last_seen": time.time()
                    }

                else:

                    vehicle = vehicles[track_id]

                    previous_x = vehicle["previous_x"]

                    vehicle["last_seen"] = time.time()

                    # Detect vertical line crossing
                    crossed_line = (
                        (previous_x < LINE_X and center_x >= LINE_X)
                        or
                        (previous_x > LINE_X and center_x <= LINE_X)
                    )

                    if crossed_line and track_id not in counted_ids:

                        # Left to right = Incoming
                        if previous_x < LINE_X and center_x >= LINE_X:
                            direction = "incoming"

                        # Right to left = Outgoing
                        else:
                            direction = "outgoing"

                        counted_ids.add(track_id)

                        if direction == "incoming":
                            incoming_total += 1
                        else:
                            outgoing_total += 1

                        print(
                            f"VEHICLE COUNTED: "
                            f"ID {track_id} | "
                            f"{vehicle_type} | "
                            f"{direction}"
                        )

                        success = send_vehicle_record(
                            vehicle_type,
                            direction
                        )

                        if not success:

                            pending_records.append({
                                "vehicle_type": vehicle_type,
                                "direction": direction,
                                "last_attempt": time.time()
                            })

                    vehicle["previous_x"] = center_x

                # Draw bounding box
                color = (
                    (0, 255, 0)
                    if track_id in counted_ids
                    else (0, 200, 255)
                )

                cv2.rectangle(
                    frame,
                    (int(x1), int(y1)),
                    (int(x2), int(y2)),
                    color,
                    2
                )

                cv2.putText(
                    frame,
                    f"ID {track_id} | {vehicle_type}",
                    (int(x1), max(20, int(y1) - 10)),
                    cv2.FONT_HERSHEY_SIMPLEX,
                    0.5,
                    color,
                    2
                )

        # =================================
        # CLEAN OLD TRACKING INFORMATION
        # =================================

        current_time = time.time()

        expired_ids = [
            track_id
            for track_id, vehicle in vehicles.items()
            if current_time - vehicle["last_seen"] > 60
        ]

        for track_id in expired_ids:
            del vehicles[track_id]

        # =================================
        # RETRY FAILED DATABASE REQUESTS
        # =================================

        process_pending_records()

        # =================================
        # DRAW VERTICAL COUNTING LINE
        # =================================

        cv2.line(
            frame,
            (LINE_X, 0),
            (LINE_X, height),
            (0, 0, 255),
            3
        )

        cv2.putText(
            frame,
            "COUNTING LINE",
            (LINE_X + 10, 30),
            cv2.FONT_HERSHEY_SIMPLEX,
            0.6,
            (0, 0, 255),
            2
        )

        # =================================
        # DRAW VEHICLE TOTALS
        # =================================

        cv2.putText(
            frame,
            f"INCOMING: {incoming_total}",
            (10, 30),
            cv2.FONT_HERSHEY_SIMPLEX,
            0.7,
            (0, 255, 0),
            2
        )

        cv2.putText(
            frame,
            f"OUTGOING: {outgoing_total}",
            (10, 60),
            cv2.FONT_HERSHEY_SIMPLEX,
            0.7,
            (255, 200, 0),
            2
        )

        cv2.putText(
            frame,
            f"Pending uploads: {len(pending_records)}",
            (10, 90),
            cv2.FONT_HERSHEY_SIMPLEX,
            0.5,
            (255, 255, 255),
            1
        )

        # =================================
        # UPDATE LIVE STREAM FRAME
        # =================================

        with frame_lock:
            latest_frame = frame.copy()

        cv2.imshow(
            "EcoTrack - Vehicle Monitoring",
            frame
        )

        if cv2.waitKey(1) & 0xFF == ord("q"):
            break

finally:

    camera_online = False

    with frame_lock:
        latest_frame = None

    cap.release()
    cv2.destroyAllWindows()

    print("\n===================================")
    print("ECOTRACK SESSION COMPLETED")
    print("Incoming:", incoming_total)
    print("Outgoing:", outgoing_total)
    print("Pending uploads:", len(pending_records))
    print("===================================")
