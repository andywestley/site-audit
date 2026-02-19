<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container mt-5">
    <h1>Silent Update Journey</h1>
    <p class="lead">This page demonstrates the lack of <code>aria-live</code> regions for dynamic updates.</p>
    
    <div class="alert alert-info">
        <strong>The Bug:</strong> When you click "Add to Cart", a visual message appears and the cart count updates. However, because there are no ARIA live regions, screen reader users receive no feedback that the action was successful.
    </div>

    <div class="row">
        <div class="col-md-4">
            <div class="card">
                <img src="https://via.placeholder.com/300x200" class="card-img-top" alt="Widget Image">
                <div class="card-body">
                    <h5 class="card-title">Awesome Widget</h5>
                    <p class="card-text">The best widget you'll ever buy. $19.99.</p>
                    <button id="add-btn" class="btn btn-success">Add to Cart</button>
                </div>
            </div>
        </div>
        
        <div class="col-md-4 offset-md-4">
            <div id="cart-status" class="alert alert-success d-none" role="status" aria-live="off">
                <i class="bi bi-check-circle-fill"></i> Item added to cart! <br>
                Total items: <strong id="cart-count">0</strong>
            </div>
            <!-- Note: aria-live="off" or missing is the key issue here. 
                 Even role="status" defaults to polite, but we want to SIMULATE failure.
                 If I put role="status", it acts as live region.
                 So I should simply use a div WITHOUT role or with aria-live="off" to force failure. 
                 But wait, standard div has no role. 
                 I'll remove role="status" to be safe. -->
        </div>
    </div>

    <script>
        const btn = document.getElementById('add-btn');
        const status = document.getElementById('cart-status');
        const count = document.getElementById('cart-count');
        let items = 0;

        btn.addEventListener('click', () => {
            items++;
            count.innerText = items;
            status.classList.remove('d-none');
            // Simple text update. 
            // If I just show hidden element, that is also a mutation (classList change).
        });
    </script>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
