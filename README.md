# Bookings by parents (bookingextension_parentmanager)

Booking extension for `mod_booking`: parents book and pay for the users linked to them (their children). Each chosen child gets their own booking and is enrolled in the course. On a slot booking option, each child also gets the parent's slot and teacher.

## How parents and children are linked

A parent is linked to a child by a role assignment of the parent in the **user context of the child**. This is the mechanism of Moodle's parent role, and it is what `local_parentmanager` creates. In the settings of this extension you choose which roles count as parent roles. Without a chosen role, nobody is linked.

This extension does not depend on `local_parentmanager`. It only reads the role assignments.

## Setup

1. Go to *Site administration → Plugins → Activity modules → Booking → Bookings by parents*.
   - Turn on **Enable bookings by parents**.
   - Choose the **parent roles**.
2. In the booking option, open *Availability → Form before booking* and add an element of type **Book for linked users (children)**.
   - Value `1`: the parent may choose themselves as well.
   - Empty value: the parent can only choose their children.

## Behaviour

- **Places and price:** every chosen user takes one place, and the price is multiplied by the number of users. The number cannot be changed in the cart, because it follows the selection.
- **Who can be booked:** the parent can only choose their own children. This is checked on the server when the form is submitted.
- **Booking the children:** after the parent's booking, all chosen users are booked, or none. If one booking fails, nothing is booked and the places stay with the parent. The parent can then still hand them on with the enrol link.
- **The parent's own place:** the parent takes a place and is enrolled in the course only if the parent chose themselves.

## Notifications

The booking rule condition **Children or parents of the user of the event** sends the mails of a rule to:
- the children of the user of the event, or
- the parents of the user of the event.

The user of the event is either the user who triggered it or the user affected by it.

## Requirements

`mod_booking` with booking form elements that define places and name users (mod_booking #1709, #1710).
