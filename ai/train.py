"""
ai/train.py — trains the two Win Projects AI models and saves them in model/delay_model.joblib.

  1. RandomForestClassifier : probability that the project finishes LATE   (risk %)
  2. RandomForestRegressor  : number of days of delay expected              (estimated real end date)

80 % of the data is used to learn, 20 % (never seen) to measure the quality; the scores are saved with the
model and shown by GET /health.

Run:  .venv\\Scripts\\python.exe train.py
"""
import json
import os
from datetime import datetime

import joblib
import pandas as pd
from sklearn.ensemble import RandomForestClassifier, RandomForestRegressor
from sklearn.metrics import accuracy_score, mean_absolute_error, roc_auc_score
from sklearn.model_selection import train_test_split

from features import FEATURES, LABELS

HERE = os.path.dirname(__file__)


def main() -> None:
    df = pd.read_csv(os.path.join(HERE, "data", "projects_history.csv"))
    X, y_late, y_days = df[FEATURES], df["is_late"], df["delay_days"]
    X_tr, X_te, yl_tr, yl_te, yd_tr, yd_te = train_test_split(X, y_late, y_days, test_size=0.2, random_state=42, stratify=y_late)

    clf = RandomForestClassifier(n_estimators=200, max_depth=10, min_samples_leaf=5, random_state=42, n_jobs=-1)
    clf.fit(X_tr, yl_tr)
    reg = RandomForestRegressor(n_estimators=200, max_depth=10, min_samples_leaf=5, random_state=42, n_jobs=-1)
    reg.fit(X_tr, yd_tr)

    proba = clf.predict_proba(X_te)[:, 1]
    metrics = {
        "accuracy": round(float(accuracy_score(yl_te, proba >= 0.5)), 3),
        "roc_auc": round(float(roc_auc_score(yl_te, proba)), 3),
        "delay_mae_days": round(float(mean_absolute_error(yd_te, reg.predict(X_te))), 1),
        "train_size": int(len(X_tr)),
        "test_size": int(len(X_te)),
    }
    importances = sorted(
        ({"feature": f, "label": LABELS[f], "importance": round(float(i), 3)} for f, i in zip(FEATURES, clf.feature_importances_)),
        key=lambda r: -r["importance"],
    )

    os.makedirs(os.path.join(HERE, "model"), exist_ok=True)
    bundle = {
        "classifier": clf,
        "regressor": reg,
        "features": FEATURES,
        "medians": X_tr.median().to_dict(),          # "typical project" values used to explain a prediction
        "metrics": metrics,
        "importances": importances,
        "trained_at": datetime.now().strftime("%Y-%m-%d %H:%M"),
    }
    joblib.dump(bundle, os.path.join(HERE, "model", "delay_model.joblib"), compress=3)
    print(json.dumps({"metrics": metrics, "importances": importances}, indent=2))


if __name__ == "__main__":
    main()
