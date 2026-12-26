import time
import os
from mqtt.client import MQTTClient
from mqtt.publisher import MQTTPublisher
from mqtt.subscriber import MQTTSubscriber


def main():
    mqtt_client = MQTTClient()
    publisher = MQTTPublisher(mqtt_client)

    # Notify backend immediately if the simulator disconnects unexpectedly.
    mqtt_client.set_will(
        "vending/machine/status",
        publisher.build_offline_will_payload(),
        qos=1,
        retain=False,
    )

    mqtt_client.connect()

    subscriber = MQTTSubscriber(mqtt_client)

    # Subscribe command dari backend
    subscriber.subscribe_commands()

    # Beri waktu untuk memastikan subscription aktif
    time.sleep(1)

    # Initial machine state
    publisher.publish_status(
        state="IDLE"
    )

    # Initial temperature telemetry
    temperature = float(
        os.getenv("SIMULATOR_TEMPERATURE_C", "85")
    )

    telemetry_interval = max(
        1.0,
        float(os.getenv("TEMPERATURE_TELEMETRY_INTERVAL", "5"))
    )

    publisher.publish_temperature(
        temperature=temperature
    )

    # Initial inventory telemetry
    # publisher.publish_inventory(
    #     slot="A01",
    #     product="Nasi Goreng",
    #     current_qty=5
    # )

    print("\n[SIMULATOR] Running...")
    print("[SIMULATOR] Waiting for commands...")
    print("[SIMULATOR] Press CTRL+C to stop.")

    try:
        while True:
            time.sleep(telemetry_interval)

            publisher.publish_temperature(
                temperature=temperature
            )

    except KeyboardInterrupt:
        print("\n[SIMULATOR] Stopping...")

    finally:
        try:
            publisher.publish_status(state="OFFLINE")
            time.sleep(0.3)
        except Exception as error:
            print(f"[SIMULATOR] Could not publish OFFLINE status: {error}")

        mqtt_client.disconnect()


if __name__ == "__main__":
    main()