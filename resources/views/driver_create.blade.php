<!doctype html>
<html lang="en">
  <head>
    <!-- Required meta tags -->
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-EVSTQN3/azprG1Anm3QDgpJLIm9Nao0Yz1ztcQTwFspd3yD65VohhpuuCOmLASjC" crossorigin="anonymous">

    <title>Franchiser</title>
  </head>
  <body>
    
    <div class="container mt-4">
        <div class="card shadow-sm">
            <div class="card-header">
                <h5 class="mb-0">Driver Add</h5>
            </div>
            <div class="card-body">

                @if(session('success'))
                    <div class="alert alert-success">
                        {{ session('success') }}
                    </div>
                @endif
                @if(session('error'))
                    <div class="alert alert-danger">
                        {{ session('error') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="alert alert-danger">
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ url('storedriver') }}" enctype="multipart/form-data">
                    @csrf
                        <div class="row">

                            <input type="hidden" name="driver_owner_id" value="{{ $owner->id }}">
                            <input type="hidden" name="service_location_id" value="{{ $owner->service_location_id }}">
                            
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="name" class="form-label">Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="name" placeholder="Enter Name">
                                    @error('name') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label class="form-label">Mobile <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <button class="btn btn-light border dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                            <span class="ms-2 country-codeno">{{ $default_dial_code ?: '+92' }}</span>
                                        </button>
                                        <input type="text" class="form-control" name="mobile" placeholder="Enter Number">
                                    </div>
                                    @error('mobile') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                    
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="gender" class="form-label">Select Gender <span class="text-danger">*</span></label>
                                    <select id="gender" class="form-select" name="gender">
                                        <option disabled selected>Choose Gender</option>
                                        <option value="male">Male</option>
                                        <option value="female">Female</option>
                                        <option value="others">Others</option>
                                    </select>
                                    @error('gender') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>

                    
                        <input type="hidden" name="country" value="{{ optional($owner->user)->country ?? $default_country_id }}">
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                                    <input type="email" class="form-control" name="email" placeholder="Enter Email">
                                    @error('email') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>

                            @if (!isset($driver))
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="password" placeholder="Enter Password">
                                    @error('password') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                    
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">Confirm Password <span class="text-danger">*</span></label>
                                    <input type="password" class="form-control" name="confirm_password" placeholder="Confirm Password">
                                    @error('confirm_password') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            @endif
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="transport_type" class="form-label">Transport Type <span class="text-danger">*</span></label>
                                    <select id="transport_type" class="form-select" name="transport_type">
                                        <option disabled selected>Select</option>
                                        <option value="taxi">Taxi</option>
                                        <option value="delivery">Delivery</option>
                                        <option value="both">Both</option>
                                    </select>
                                    @error('transport_type') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="vehicle_type" class="form-label">Vehicle Type <span class="text-danger">*</span></label>
                                    <select id="vehicle_type" class="form-select" name="vehicle_type">
                                        <option disabled selected>Select</option>
                                        @foreach ($vehicleTypes as $vehicle)
                                            <option value="{{ $vehicle->id }}">{{ $vehicle->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('vehicle_type') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>

                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="vehicle_make" class="form-label">Vehicle Make <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="vehicle_make" placeholder="Enter Vehicle Make">
                                    @error('vehicle_make') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>

                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="vehicle_model" class="form-label">Vehicle Model <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="vehicle_model" placeholder="Enter Vehicle Model">
                                    @error('vehicle_model') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                    
                    
                            <div class="col-sm-6">
                                <div class="mb-3">
                                <label for="car_color" class="form-label">Vehicle Color <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="car_color" placeholder="Enter Car color">
                                    @error('car_color') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            
                            <div class="col-sm-6">
                                <div class="mb-3">
                                <label for="car_number" class="form-label">Vehicle Number <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="car_number" placeholder="Enter Car Number">
                                    @error('car_number') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
               
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="car_model" class="form-label">Vehicle Model <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="car_model" placeholder="Enter Car Model">
                                    @error('car_model') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>

    
                            <div class="col-sm-6">
                                <div class="mb-3">
                                    <label for="vehicle_make" class="form-label">Profile Picture <span class="text-danger">*</span></label>
                                    <input type="file" class="form-control" name="profile_picture">
                                    @error('profile_picture') <span class="text-danger">{{ $message }}</span> @enderror
                                </div>
                            </div>
                    
                            <div class="col-12 text-end">
                                <button type="submit" class="btn btn-primary">Submit</button>
                            </div>
                        </div>
                    </form>
            </div>
        </div>
    </div>
    

    <script>
    document.addEventListener("DOMContentLoaded", function () {
        const transportTypeSelect = document.getElementById("transport_type");
        const vehicleTypeSelect = document.getElementById("vehicle_type");

        const allVehicles = @json($vehicleTypes); // Get vehicle data from PHP

        function filterVehicles() {
            const selectedType = transportTypeSelect.value;

            // Clear existing options
            vehicleTypeSelect.innerHTML = '<option disabled selected>Select</option>';

            // Filter and append vehicles
            allVehicles.forEach(vehicle => {
                if (vehicle.is_taxi === selectedType) {
                    let option = document.createElement("option");
                    option.value = vehicle.id;
                    option.textContent = vehicle.name;
                    vehicleTypeSelect.appendChild(option);
                }
            });
        }

        // Event listener for transport type change
        transportTypeSelect.addEventListener("change", filterVehicles);
    });
</script>


    <!-- Optional JavaScript; choose one of the two! -->

    <!-- Option 1: Bootstrap Bundle with Popper -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-MrcW6ZMFYlzcLA8Nl+NtUVF0sA7MsXsP1UyJoMp4YLEuNSfAP+JcXn/tWtIaxVXM" crossorigin="anonymous"></script>

    <!-- Option 2: Separate Popper and Bootstrap JS -->
    <!--
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.9.2/dist/umd/popper.min.js" integrity="sha384-IQsoLXl5PILFhosVNubq5LC7Qb9DXgDA9i+tQ8Zj3iwWAwPtgFTxbJ8NT4GN1R8p" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.0.2/dist/js/bootstrap.min.js" integrity="sha384-cVKIPhGWiC2Al4u+LWgxfKTRIcfu0JTxR+EQDz/bgldoEyl4H0zUF0QKbrJ0EcQF" crossorigin="anonymous"></script>
    -->
  </body>
</html>
