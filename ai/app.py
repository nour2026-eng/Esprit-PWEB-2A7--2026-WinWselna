"""
ai/app.py — local AI service of Win Projects (Flask). Listens ONLY on 127.0.0.1:5005 (not reachable from outside).

  GET  /health   -> {"ok": true, "trained_at": ..., "metrics": {...}, "importances": [...]}
  POST /predict  -> body {"projects": [{"id": 3, "budget_m": 2.5, "duration_days": 540, ...}, ...]}
                 <- {"predictions": [{"id": 3, "risk": 0.72, "level": "high", "delay_days": 95,
                                       "factors": [{"label": "Late milestones", "impact": 0.21}, ...]}]}

"factors" explains each prediction: every feature is replaced in turn by the value of a typical project
(the training median); the features whose replacement lowers the risk the most are the reasons of the risk.

Run:  .venv\\Scripts\\python.exe app.py      (or double-click start-ai.bat)
"""
import os

import joblib
import pandas as pd
from flask import Flask, jsonify, request

from features import FEATURES, LABELS

HERE = os.path.dirname(__file__)
MODEL_PATH = os.path.join(HERE, "model", "delay_model.joblib")
if not os.path.exists(MODEL_PATH):
    raise SystemExit("No model yet: run setup.bat (or generate_dataset.py then train.py) first.")

BUNDLE = joblib.load(MODEL_PATH)
CLF, REG, MEDIANS = BUNDLE["classifier"], BUNDLE["regressor"], BUNDLE["medians"]
MAX_PROJECTS = 500
LIMITS = {  # accepted ranges: anything outside is clipped (the API never trusts its input)
    "budget_m": (0, 10000), "duration_days": (1, 20000), "elapsed_ratio": (0, 3), "progress": (0, 1),
    "schedule_gap": (-3, 3), "milestones": (0, 500), "late_ratio": (0, 1), "active": (0, 1),
}

app = Flask(__name__)


def level(risk: float) -> str:
    return "low" if risk < 0.35 else ("medium" if risk < 0.65 else "high")


def clean(raw: dict) -> dict:
    row = {}
    for f in FEATURES:
        try:
            v = float(raw.get(f, MEDIANS[f]))
        except (TypeError, ValueError):
            v = float(MEDIANS[f])
        lo, hi = LIMITS[f]
        row[f] = min(max(v, lo), hi)
    return row


@app.get("/health")
def health():
    return jsonify(ok=True, trained_at=BUNDLE["trained_at"], metrics=BUNDLE["metrics"], importances=BUNDLE["importances"])


@app.post("/predict")
def predict():
    body = request.get_json(silent=True) or {}
    projects = body.get("projects")
    if not isinstance(projects, list) or not projects:
        return jsonify(error="Send {'projects': [ {...features...} ]}"), 400
    projects = projects[:MAX_PROJECTS]

    rows = [clean(p if isinstance(p, dict) else {}) for p in projects]
    X = pd.DataFrame(rows, columns=FEATURES)
    risks = CLF.predict_proba(X)[:, 1]
    days = REG.predict(X)

    # explanation: risk drop when one feature is set back to a typical value
    impacts = {}
    for f in FEATURES:
        Xf = X.copy()
        Xf[f] = MEDIANS[f]
        impacts[f] = risks - CLF.predict_proba(Xf)[:, 1]

    out = []
    for i, p in enumerate(projects):
        r = float(risks[i])
        factors = sorted(
            ({"feature": f, "label": LABELS[f], "impact": round(float(impacts[f][i]), 3)} for f in FEATURES if impacts[f][i] > 0.02),
            key=lambda x: -x["impact"],
        )[:3]
        out.append({
            "id": p.get("id") if isinstance(p, dict) else None,
            "risk": round(r, 3),
            "level": level(r),
            "delay_days": int(max(0, round(float(days[i])))) if r >= 0.35 else 0,
            "factors": factors,
        })
    return jsonify(predictions=out)


if __name__ == "__main__":
    # 127.0.0.1 only: the service is used by PHP on the same computer, never exposed on the network
    app.run(host="127.0.0.1", port=5005, debug=False)
