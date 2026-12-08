#!/usr/bin/env python3
"""Send Asterisk extension state to the ERP as signed agent activity."""
import hashlib
import hmac
import json
import os
import socket
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid


# A hint's state can include ringing or hold combined with an active call.
AVAILABILITY = {0: "available", 1: "busy", 2: "busy", 4: "offline",
                8: "busy", 9: "busy", 16: "busy", 17: "busy"}


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


def ami_action(connection, stream, **fields):
    if any("\r" in value or "\n" in value for value in fields.values()):
        raise ValueError("AMI settings must be single-line values.")

    action_id = uuid.uuid4().hex
    fields["ActionID"] = action_id
    message = "".join(f"{key}: {value}\r\n" for key, value in fields.items())
    connection.sendall((message + "\r\n").encode())
    while line := stream.readline(8192):
        response = {}
        while line.strip():
            key, separator, value = line.decode().partition(":")
            if separator:
                response[key.lower()] = value.strip()
            line = stream.readline(8192)
        if response.get("actionid") == action_id and "response" in response:
            return response
    raise ConnectionError("AMI closed its connection before replying.")


def read_states(username, password, port, targets):
    states = {}
    with socket.create_connection(("127.0.0.1", port), timeout=5) as connection:
        with connection.makefile("rb") as stream:
            banner = stream.readline(8192)
            if not banner.startswith(b"Asterisk Call Manager/"):
                raise ConnectionError("The local AMI listener did not identify itself.")
            reply = ami_action(connection, stream, Action="Login",
                               Username=username, Secret=password, Events="off")
            if reply.get("response") != "Success":
                raise ConnectionError("AMI authentication failed.")
            for extension, context in targets:
                reply = ami_action(connection, stream, Action="ExtensionState",
                                   Exten=extension, Context=context)
                if reply.get("response") == "Success":
                    status = reply.get("status", "")
                    if status.isdecimal() and int(status) in AVAILABILITY:
                        states[extension] = AVAILABILITY[int(status)]
    return states


def send_activity(opener, url, secret, extension, availability):
    body = json.dumps({"event": "agent.activity", "extension": extension,
                       "availability": availability}).encode()
    timestamp = str(int(time.time()))
    signature = hmac.new(secret, timestamp.encode() + b"." + body, hashlib.sha256)
    request = urllib.request.Request(url, data=body, headers={
        "Accept": "application/json",
        "Content-Type": "application/json",
        "X-PBX-Timestamp": timestamp,
        "X-PBX-Signature": signature.hexdigest(),
    })
    with opener.open(request, timeout=10) as response:
        result = json.load(response)
    if not isinstance(result, dict) or not isinstance(result.get("applied"), bool):
        raise ValueError("The ERP did not acknowledge the mapped extension.")
    return result["applied"]


def main():
    url = os.environ["ERP_PBX_EVENT_URL"]
    parsed_url = urllib.parse.urlsplit(url)
    if parsed_url.scheme != "https" or not parsed_url.hostname or parsed_url.username is not None:
        raise ValueError("Set ERP_PBX_EVENT_URL to the profile's HTTPS event URL.")

    targets = [item.strip().split("@") for item in os.environ["PBX_ACTIVITY_HINTS"].split(",")]
    if any(len(target) != 2 or not all(target) for target in targets):
        raise ValueError("Set PBX_ACTIVITY_HINTS to comma-separated extension@context values.")
    if len({target[0] for target in targets}) != len(targets) or len(targets) > 120:
        raise ValueError("Configure at most 120 unique extensions per profile.")

    secret = os.environ["ERP_PBX_WEBHOOK_SECRET"].encode()
    if not secret:
        raise ValueError("Set the signing secret for the receiving ERP profile.")
    states = read_states(os.environ["PBX_AMI_USERNAME"], os.environ["PBX_AMI_SECRET"],
                         int(os.environ.get("PBX_AMI_PORT", "5038")), targets)
    opener = urllib.request.build_opener(NoRedirect())
    applied = 0
    for extension, availability in states.items():
        applied += send_activity(opener, url, secret, extension, availability)
    print(f"ERP updated {applied}/{len(targets)} mapped extensions.")
    if applied != len(targets):
        print("Check the Asterisk hint contexts and the receiving profile's ERP mappings.",
              file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    try:
        sys.exit(main())
    except urllib.error.HTTPError as error:
        sys.exit(f"ERP returned HTTP {error.code}. Check the event URL, signature, profile, and rate limit.")
    except (ConnectionError, TimeoutError, urllib.error.URLError):
        sys.exit("Could not read local AMI or deliver the event over HTTPS. Check connectivity and AMI access.")
    except (KeyError, ValueError):
        sys.exit("Check the relay's environment variables, hint list, and ERP event response.")
