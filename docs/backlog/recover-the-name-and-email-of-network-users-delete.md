---
id: BL-79
title: Recover the name and email of network users deleted before B-23 on the other sites
kind: deferred
status: open
from: B-23
affects: []
default: 
decision:
created: 2026-12-24
---
# BL-79 Recover the name and email of network users deleted before B-23 on the other sites

<!-- yay:links -->
[B-23](../bugs/2026-12-24-deleting-a-network-user-keeps-their-name-and-email.md)
<!-- /yay:links -->

B-23 keeps the name and email on every site from now on. Records whose user was deleted from the network before it still show "?" on the other sites, and an erase by email doesn't find them there.

The site the deletion ran on still has the `account_deleted` snapshot, unless it was erased there, so a one-time step could copy it to the network's other sites with that user id. It waited because it changes stored data on an update, and copying personal data between sites needs a decision: a site that already erased the customer must not get the email back.
