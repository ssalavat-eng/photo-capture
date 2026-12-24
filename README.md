## Student Photo Capture with HikCentral API Integration
### Overview

A web-based photo capture functionality developed with AI assistance and integrated into an existing university student management system.

The solution allows study managers to retrieve existing student photographs from HikCentral, capture new photographs using a webcam or smartphone, and upload them directly to HikCentral through its API.

### Background

Previously, updating student photographs in the university's HikCentral turnstile system required dedicated photo sessions organized by IT staff.

Students had to attend scheduled sessions, where IT personnel captured their photographs using HikCentral software and dedicated facial scanning devices.

The goal was to simplify this process by enabling study managers to capture or update student photographs whenever students were physically present, without involving IT staff.

### AI-Assisted Development

I used AI to generate the initial implementation of the browser-based photo capture functionality.

Although the generated code provided a useful starting point, it required several iterations, corrections, and UI improvements before it could be used effectively.

### What I Had to Fix and Improve

#### 1. Camera Lens Selection

The initial AI-generated implementation used a wide-angle camera lens on smartphones.

As a result, the smartphone had to be positioned uncomfortably close to the student's face to capture an appropriately framed photograph.

Through several iterations with the AI assistant, I refined the camera configuration to achieve a more natural photo capture experience using a regular camera view.

#### 2. Photo Dimensions

The initial implementation did not produce photographs with the required dimensions.

I corrected the image dimensions to ensure the captured photographs were suitable for the intended use in HikCentral.

#### 3. User Interface Redesign

The initial UI suggested by AI was not suitable for the actual workflow of study managers.

I redesigned the interface to make the process more intuitive and practical.

The final interface consists of two sections:

* **Existing Photo:** Retrieves and displays the student's current photograph from HikCentral, allowing staff to verify whether an update is necessary.
* **Photo Capture:** Allows staff to capture, preview, and retake a photograph before saving it directly to HikCentral.

### Technology Stack
* **Frontend:** JavaScript, jQuery, Bootstrap 4
* **Backend:** PHP 7.2
* **Integration:** HikCentral API
* **Camera:** Browser-based webcam and smartphone camera access

### Outcome

The completed functionality allows study managers to independently update student photographs during regular student visits, eliminating the need for separately scheduled photo sessions and routine IT staff involvement.

### Key Takeaway

This project demonstrates how I approach AI-assisted development.

Rather than treating AI-generated code as a finished solution, I use it as a starting point, evaluate its behavior in real-world conditions, identify shortcomings, and iteratively improve the implementation.

**AI accelerated the initial development, while my contribution focused on identifying and resolving practical issues, improving usability, and ensuring the functionality met the actual requirements.**
