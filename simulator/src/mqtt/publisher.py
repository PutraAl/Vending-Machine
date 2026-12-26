import json
import os


class MQTTPublisher:
    def __init__(self, mqtt_client):
        self.mqtt = mqtt_client

        raw_device_uid = os.getenv("MQTT_DEVICE_UID", "").strip()
        self.device_uid = raw_device_uid or None

        raw_machine_id = os.getenv("MQTT_MACHINE_ID", "").strip()
        if raw_machine_id:
            self.machine_id = int(raw_machine_id)
        elif self.device_uid:
            self.machine_id = None
        else:
            self.machine_id = 1

    def _identity_payload(self):
        payload = {}

        if self.device_uid:
            payload["device_uid"] = self.device_uid

        if self.machine_id is not None:
            payload["machine_id"] = self.machine_id

        return payload

    def build_offline_will_payload(self):
        return json.dumps({
            **self._identity_payload(),
            "state": "OFFLINE",
        })

    def publish_status(
        self,
        state,
        dispense_id=None,
        slot=None,
    ):
        topic = "vending/machine/status"

        payload = {
            **self._identity_payload(),
            "state": state,
        }

        if dispense_id is not None:
            payload["dispense_id"] = dispense_id

        if slot is not None:
            payload["slot"] = slot

        message = json.dumps(payload)

        self.mqtt.publish(topic, message)

        print(
            f"[MQTT] STATUS → {topic} | {message}"
        )

    def publish_temperature(self, temperature):
        topic = "vending/machine/temperature"

        payload = {
            **self._identity_payload(),
            "temperature": temperature,
        }

        message = json.dumps(payload)

        self.mqtt.publish(topic, message)

        print(
            f"[MQTT] TEMPERATURE → {topic} | {message}"
        )

    def publish_inventory(
        self,
        slot,
        product,
        current_qty,
    ):
        topic = "vending/machine/inventory"

        payload = {
            **self._identity_payload(),
            "slot": slot,
            "product": product,
            "current_qty": current_qty,
        }

        message = json.dumps(payload)

        self.mqtt.publish(topic, message)

        print(
            f"[MQTT] INVENTORY → {topic} | {message}"
        )

    def publish_error(
        self,
        error,
        dispense_id=None,
        slot=None,
    ):
        topic = "vending/machine/error"

        payload = {
            **self._identity_payload(),
            "error": error,
        }

        if dispense_id is not None:
            payload["dispense_id"] = dispense_id

        if slot is not None:
            payload["slot"] = slot

        message = json.dumps(payload)

        self.mqtt.publish(topic, message)

        print(
            f"[MQTT] ERROR → {topic} | {message}"
        )