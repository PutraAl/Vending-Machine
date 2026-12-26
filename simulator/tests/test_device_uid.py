import json
import os
import sys
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path
from types import SimpleNamespace
from unittest.mock import patch

SIMULATOR_SRC = Path(__file__).resolve().parents[1] / "src"
if str(SIMULATOR_SRC) not in sys.path:
    sys.path.insert(0, str(SIMULATOR_SRC))

from mqtt.publisher import MQTTPublisher
from mqtt.subscriber import MQTTSubscriber


class FakeMQTTClient:
    def __init__(self):
        self.published = []
        self.client = SimpleNamespace(on_message=None)

    def publish(self, topic, message):
        self.published.append((topic, json.loads(message)))

    def subscribe(self, topic, qos=1):
        return True


def make_message(payload, qos=1, retain=False):
    return SimpleNamespace(
        payload=json.dumps(payload).encode("utf-8"),
        qos=qos,
        retain=retain,
    )


def future_expiry():
    return (datetime.now(timezone.utc) + timedelta(seconds=30)).isoformat()


class DeviceUidTests(unittest.TestCase):
    def test_publisher_with_device_uid_only(self):
        fake = FakeMQTTClient()
        with patch.dict(os.environ, {"MQTT_DEVICE_UID": "DEV-ABC123", "MQTT_MACHINE_ID": ""}, clear=False):
            pub = MQTTPublisher(fake)
            pub.publish_temperature(72.5)

        topic, payload = fake.published[0]
        self.assertEqual(topic, "vending/machine/temperature")
        self.assertEqual(payload["device_uid"], "DEV-ABC123")
        self.assertNotIn("machine_id", payload)
        self.assertEqual(payload["temperature"], 72.5)

    def test_publisher_with_both_device_uid_and_machine_id(self):
        fake = FakeMQTTClient()
        with patch.dict(os.environ, {"MQTT_DEVICE_UID": "DEV-ABC123", "MQTT_MACHINE_ID": "7"}, clear=False):
            pub = MQTTPublisher(fake)
            pub.publish_status("IDLE")

        _, payload = fake.published[0]
        self.assertEqual(payload["device_uid"], "DEV-ABC123")
        self.assertEqual(payload["machine_id"], 7)

    def test_publisher_legacy_machine_id_only(self):
        fake = FakeMQTTClient()
        with patch.dict(os.environ, {"MQTT_DEVICE_UID": "", "MQTT_MACHINE_ID": "3"}, clear=False):
            pub = MQTTPublisher(fake)
            pub.publish_temperature(70.0)

        _, payload = fake.published[0]
        self.assertNotIn("device_uid", payload)
        self.assertEqual(payload["machine_id"], 3)

    def test_subscriber_accepts_matching_device_uid(self):
        fake = FakeMQTTClient()
        env = {
            "MQTT_DEVICE_UID": "DEV-ABC123",
            "MQTT_MACHINE_ID": "",
            "MQTT_REQUIRE_MACHINE_ID": "true",
            "MQTT_REQUIRE_COMMAND_EXPIRY": "true",
        }
        with patch.dict(os.environ, env, clear=False):
            sub = MQTTSubscriber(fake)
            with patch.object(sub, "_claim_command", return_value={"is_new": True, "same_command": True}):
                with patch.object(sub, "_process_dispense", return_value="DONE") as proc:
                    with patch.object(sub, "_update_command"):
                        sub._on_message(
                            None,
                            None,
                            make_message({
                                "command": "DISPENSE",
                                "device_uid": "DEV-ABC123",
                                "dispense_id": 999001,
                                "slot": "A01",
                                "quantity": 1,
                                "expires_at": future_expiry(),
                            }),
                        )
                        proc.assert_called_once()

    def test_subscriber_rejects_wrong_device_uid(self):
        fake = FakeMQTTClient()
        env = {
            "MQTT_DEVICE_UID": "DEV-ABC123",
            "MQTT_MACHINE_ID": "",
            "MQTT_REQUIRE_MACHINE_ID": "true",
            "MQTT_REQUIRE_COMMAND_EXPIRY": "true",
        }
        with patch.dict(os.environ, env, clear=False):
            sub = MQTTSubscriber(fake)
            sub._on_message(
                None,
                None,
                make_message({
                    "command": "DISPENSE",
                    "device_uid": "DEV-OTHER",
                    "dispense_id": 999002,
                    "slot": "A01",
                    "quantity": 1,
                    "expires_at": future_expiry(),
                }),
            )

        topic, payload = fake.published[0]
        self.assertEqual(topic, "vending/machine/error")
        self.assertEqual(payload["error"], "WRONG_DEVICE_UID")

    def test_subscriber_rejects_missing_device_uid(self):
        fake = FakeMQTTClient()
        env = {
            "MQTT_DEVICE_UID": "DEV-ABC123",
            "MQTT_MACHINE_ID": "",
            "MQTT_REQUIRE_MACHINE_ID": "true",
            "MQTT_REQUIRE_COMMAND_EXPIRY": "true",
        }
        with patch.dict(os.environ, env, clear=False):
            sub = MQTTSubscriber(fake)
            sub._on_message(
                None,
                None,
                make_message({
                    "command": "DISPENSE",
                    "dispense_id": 999003,
                    "slot": "A01",
                    "quantity": 1,
                    "expires_at": future_expiry(),
                }),
            )

        topic, payload = fake.published[0]
        self.assertEqual(topic, "vending/machine/error")
        self.assertEqual(payload["error"], "MISSING_DEVICE_UID")

    def test_subscriber_legacy_machine_id_compatibility(self):
        fake = FakeMQTTClient()
        env = {
            "MQTT_DEVICE_UID": "",
            "MQTT_MACHINE_ID": "5",
            "MQTT_REQUIRE_MACHINE_ID": "true",
            "MQTT_REQUIRE_COMMAND_EXPIRY": "true",
        }
        with patch.dict(os.environ, env, clear=False):
            sub = MQTTSubscriber(fake)
            sub._on_message(
                None,
                None,
                make_message({
                    "command": "DISPENSE",
                    "machine_id": 6,
                    "dispense_id": 999004,
                    "slot": "A01",
                    "quantity": 1,
                    "expires_at": future_expiry(),
                }),
            )

        topic, payload = fake.published[0]
        self.assertEqual(topic, "vending/machine/error")
        self.assertEqual(payload["error"], "WRONG_MACHINE_ID")

    def test_offline_will_payload_uses_configured_identity(self):
        fake = FakeMQTTClient()
        with patch.dict(os.environ, {"MQTT_DEVICE_UID": "DEV-WILL123", "MQTT_MACHINE_ID": ""}, clear=False):
            pub = MQTTPublisher(fake)
            payload = json.loads(pub.build_offline_will_payload())
        self.assertEqual(payload, {"device_uid": "DEV-WILL123", "state": "OFFLINE"})

        with patch.dict(os.environ, {"MQTT_DEVICE_UID": "", "MQTT_MACHINE_ID": "9"}, clear=False):
            pub = MQTTPublisher(fake)
            payload = json.loads(pub.build_offline_will_payload())
        self.assertEqual(payload, {"machine_id": 9, "state": "OFFLINE"})


if __name__ == "__main__":
    unittest.main()
